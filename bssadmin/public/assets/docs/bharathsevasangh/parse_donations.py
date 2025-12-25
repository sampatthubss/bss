#!/usr/bin/env python3
# -*- coding: utf-8 -*-

import os
import re
import sys
import base64
from pathlib import Path
from typing import Tuple, List

import pandas as pd
import mysql.connector
from datetime import datetime

# ---------- DB CONFIG ----------
DB_CFG = {
    "host":     "127.0.0.1",
    "port":     3306,
    "user":     "root",
    "password": "admin",
    "database": "charity_db",
}

# ---------- CONSTANTS ----------
PAN_DEFAULT = "AAAAA9999A"
PLACEHOLDER_PAN = "AAAAA9999A"
FALLBACK_DATE = pd.Timestamp(1900, 1, 1)  # -> "01-01-1900"
DATE_DISPLAY_FMT = "dd-mm-yyyy"
FIXED_TS = "2025-10-20 08:25:00"          # createdat/updatedat
PLACEHOLDER_PHONE = "9999999999"

PAN_KEY_VERSION = "v1"
_PAN_RE = re.compile(r"^[A-Z]{5}[0-9]{4}[A-Z]$")

# ---------- Crypto backends (prefer libsodium, else AES-GCM) ----------
try:
    from nacl.bindings import (
        crypto_aead_xchacha20poly1305_ietf_encrypt,
        crypto_aead_xchacha20poly1305_ietf_NPUBBYTES,
        crypto_aead_xchacha20poly1305_ietf_KEYBYTES,
    )
    HAVE_SODIUM = True
except Exception:
    HAVE_SODIUM = False

try:
    from cryptography.hazmat.primitives.ciphers.aead import AESGCM
    HAVE_AESGCM = True
except Exception:
    HAVE_AESGCM = False

# ---------- PAN helpers ----------
def pan_mask(pan: str) -> str:
    pan = (pan or "").strip().upper()
    n = len(pan)
    if n <= 4:
        return ("X" * max(0, n - 1)) + pan[-1:] if n else ""
    return pan[:3] + ("X" * (n - 4)) + pan[-1:]

def _get_master_key_raw() -> bytes:
    b64 = os.getenv("PAN_MASTER_KEY", "")
    if not b64:
        raise RuntimeError("PAN_MASTER_KEY not configured")
    raw = base64.b64decode(b64, validate=True)
    return raw

def pan_encrypt(pan: str, key_version: str = "v1") -> str:
    """
    Format: 'v1.' + base64(nonce|cipher) using libsodium XChaCha20-Poly1305-IETF
    Fallback: 'v1.' + base64(iv|tag|cipher) using AES-256-GCM (matches your PHP).
    """
    pan = (pan or "").strip().upper()
    if not pan:
        return ""
    key = _get_master_key_raw()

    # ----- Try libsodium XChaCha20-Poly1305-IETF (preferred) -----
    try:
        from nacl.bindings import (
            crypto_aead_xchacha20poly1305_ietf_encrypt,
            crypto_aead_xchacha20poly1305_ietf_NPUBBYTES,
        )
        import os as _os
        if len(key) != 32:
            raise RuntimeError("PAN key must be 32 bytes for sodium")
        nonce = _os.urandom(crypto_aead_xchacha20poly1305_ietf_NPUBBYTES)
        cipher = crypto_aead_xchacha20poly1305_ietf_encrypt(pan.encode("utf-8"), b"", nonce, key)
        payload = nonce + cipher  # (nonce | cipher+mac)
        return f"{key_version}.{base64.b64encode(payload).decode('ascii')}"
    except Exception:
        pass

    # ----- Fallback: AES-256-GCM (OpenSSL-compatible layout iv|tag|cipher) -----
    try:
        from cryptography.hazmat.primitives.ciphers.aead import AESGCM
        if len(key) != 32:
            raise RuntimeError("PAN key must be 32 bytes for AES-256-GCM")
        aesgcm = AESGCM(key)
        iv = os.urandom(12)  # 96-bit IV
        ct_tag = aesgcm.encrypt(iv, pan.encode("utf-8"), None)  # returns cipher||tag (16B)
        tag = ct_tag[-16:]
        cipher = ct_tag[:-16]
        payload = iv + tag + cipher  # to mirror your PHP storage
        return f"{key_version}.{base64.b64encode(payload).decode('ascii')}"
    except Exception as e:
        raise RuntimeError(f"PAN encrypt failed: {e}") from e

def pan_mask(pan: str) -> str:
    pan = (pan or "").strip()
    ln = len(pan)
    if ln <= 4:
        return ("X" * max(0, ln - 1)) + pan[-1:] if ln else ""
    # show first 3 and last 1
    return pan[:3] + ("X" * (ln - 4)) + pan[-1:]

def _get_master_key_raw() -> bytes:
    raw = base64.b64decode("rwpA/qTZBQaqlltoOI9YVGo1hTL51Q/fEf/cSEfDXto=", validate=True)
    if len(raw) != 32:
        raise RuntimeError("PAN key must be 32 bytes")
    return raw

# ---------- Parsing utilities ----------
PAN_FLEX_RE = re.compile(r"([A-Za-z]{5})\s*([0-9]{4})\s*([A-Za-z])")

def resolve_column(target: str, cols: List[str]) -> str:
    # direct match (case-insensitive)
    for c in cols:
        if c.strip().lower() == target.lower():
            return c
    # fuzzy remove spaces & dots
    norm = re.sub(r"[\s\.]+", "", target.lower())
    for c in cols:
        if re.sub(r"[\s\.]+", "", c.lower()) == norm:
            return c
    raise KeyError(f"Missing expected column: {target}")

def parse_date_to_ts(val) -> pd.Timestamp:
    """
    Robust date parser (no flips):
    - Excel serials
    - ISO (yyyy-mm-dd, yyyy-mm-dd HH:MM:SS)
    - Named-month (e.g., 12-Jun-25)
    - Numeric dd-mm-yyyy / dd/mm/yyyy
    - Fallback -> 1900-01-01
    """
    if val is None or (isinstance(val, str) and val.strip() == ""):
        return FALLBACK_DATE

    s = str(val).strip()

    # 1) Excel serial number (pure digits)
    if re.fullmatch(r"\d{1,7}", s):
        try:
            num = int(s)
            return pd.Timestamp("1899-12-30") + pd.to_timedelta(num, unit="D")
        except Exception:
            return FALLBACK_DATE

    # 2) ISO with time
    try:
        dt = pd.to_datetime(s, format="%Y-%m-%d %H:%M:%S", errors="raise")
        return pd.Timestamp(dt)
    except Exception:
        pass

    # 3) ISO date only
    try:
        dt = pd.to_datetime(s, format="%Y-%m-%d", errors="raise")
        return pd.Timestamp(dt)
    except Exception:
        pass

    # 4) Named month variants
    for fmt in ("%d-%b-%y", "%d-%b-%Y", "%d-%B-%y", "%d-%B-%Y",
                "%d/%b/%y", "%d/%b/%Y", "%d/%B/%y", "%d/%B/%Y"):
        try:
            dt = pd.to_datetime(s, format=fmt, errors="raise")
            return pd.Timestamp(dt)
        except Exception:
            continue

    # 5) Numeric day-first
    for fmt in ("%d-%m-%Y", "%d/%m/%Y", "%d-%m-%y", "%d/%m/%y"):
        try:
            dt = pd.to_datetime(s, format=fmt, errors="raise")
            return pd.Timestamp(dt)
        except Exception:
            continue

    # 6) Last-resort parser
    dt = pd.to_datetime(s, errors="coerce", dayfirst=True)
    if pd.isna(dt):
        return FALLBACK_DATE
    return pd.Timestamp(dt)

def parse_amount(val):
    """
    Parse donation amount.
    - None or empty -> pd.NA
    - Exactly one numeric token -> float(value)
    - 0 or >1 numeric tokens (e.g., '43000  53300') -> 0.0
    """
    if val is None:
        return 0.0

    s = str(val).strip()
    if s == "":
        return 0.0

    # Remove common currency symbols and thousand separators
    s_clean = re.sub(r"[₹$,]", "", s)

    # Extract numeric tokens (supports decimals). Spaces between numbers => multiple tokens.
    nums = re.findall(r"\d+(?:\.\d+)?", s_clean)

    if len(nums) == 1:
        try:
            return float(nums[0])
        except Exception:
            return 0.0  # malformed single token
    else:
        # 0 tokens or multiple tokens -> flag as 0.0 for later correction
        return 0.0

def parse_donor_no(val):
    if val is None or str(val).strip() == "":
        return pd.NA
    s = str(val).strip()
    if re.fullmatch(r"-?\d+", s):
        try:
            return int(s)
        except Exception:
            return pd.NA
    return pd.NA

def parse_mobile(val) -> str:
    if val is None:
        return "9999999999"
    digits = re.sub(r"\D", "", str(val))
    if len(digits) >= 10:
        digits = digits[-10:]
    return digits if len(digits) == 10 else "9999999999"

def extract_pan(text: str) -> str:
    if not text:
        return PAN_DEFAULT
    m = PAN_FLEX_RE.search(text)
    if not m:
        return PAN_DEFAULT
    return (m.group(1) + m.group(2) + m.group(3)).upper()

def clean_name_and_pan(raw_name: str) -> Tuple[str, str]:
    if raw_name is None:
        return ("", PAN_DEFAULT)
    s = str(raw_name).strip()
    pan = extract_pan(s)
    s = re.sub(r"\(([^)]*pan[^)]*)\)", "", s, flags=re.IGNORECASE)
    s = re.sub(r"\(([A-Za-z\s]*[0-9]{4}\s*[A-Za-z])\)", "", s, flags=re.IGNORECASE)
    s = re.sub(
        r"(PAN\s*No\.?|PAN\s*#|Pan\s*#|PAN|Pan)\s*[#:]*\s*[A-Za-z]{5}\s*[0-9]{4}\s*[A-Za-z]",
        "",
        s,
        flags=re.IGNORECASE,
    )
    s = re.sub(r"\s+", " ", s).strip(" -–—,:;/").strip()
    return (s, pan)

# ---- MODE OF PAYMENT classification ----
def _has_word(s: str, token: str) -> bool:
    return re.search(rf"\b{re.escape(token)}\b", s) is not None

def classify_mode(desc: str) -> int:
    if desc is None:
        return 100
    s = str(desc).upper()
    s = re.sub(r"\s+", " ", s)

    # explicit/aliases
    if "YONO" in s: return 7
    if "KIND" in s: return 10
    if _has_word(s, "SBI AC NO"): return 11
    if _has_word(s, "SBI A/C NO"): return 11
    if _has_word(s, "SBI A/C"): return 11
    if _has_word(s, "SB a/c Transfer"): return 11 
    if _has_word(s, "S B a/c Transfer"): return 11 
    if _has_word(s, "sbi a/c Transfer"): return 11 
    if _has_word(s, "S.I. Transfer"): return 11  

    # core rules
    if "UPI" in s: return 1
    if "NEFT" in s or "BANK TRANSFER" in s: return 4

    sb_patterns = [
        r"\bS/[B]\b", r"\bS\.B\.\b", r"\bS\.B\.\s*A/?C\b",
        r"\bSB\s*A/?C\b", r"\bSB\s*A/?C\s*NO\.?\b",
        r"\bS\.B\.\s*A/?C\s*NO\.?\b", r"\bSBI\s*SB\s*A/?C\b",
    ]
    for pat in sb_patterns:
        if re.search(pat, s): return 11

    if "RTGS" in s: return 6
    if "CASH" in s: return 2

    if _has_word(s, "CHECK") or _has_word(s, "CHQ") or _has_word(s, "CH"):
        return 3

    if "IMPS" in s: return 5

    # cards
    if "CREDIT CARD" in s or _has_word(s, "CR CARD") or "CREDITCARD" in s:
        return 9
    if "DEBIT CARD" in s or _has_word(s, "DB CARD") or "DEBITCARD" in s:
        return 8

    return 100

# ---------- Parse -> Excel -> DB ----------
def transform_and_load(in_xlsx: Path, out_xlsx: Path):
    # Read
    df = pd.read_excel(in_xlsx, dtype=str)
    df.columns = [str(c).strip() for c in df.columns]

    # Resolve column names (tolerant to case/spacing/dots)
    sl_col   = resolve_column("SL.NO.", df.columns)
    date_col = resolve_column("DATE", df.columns)
    amt_col  = resolve_column("AMOUNT", df.columns)
    dno_col  = resolve_column("DONOR NO", df.columns)
    mop_col  = resolve_column("MODE OF PAYMENT", df.columns)
    name_col = resolve_column("NAME", df.columns)
    addr_col = resolve_column("ADDRESS", df.columns)
    mob_col  = resolve_column("MOB NO", df.columns)

    rows = []
    corrections = []

    for idx, row in df.iterrows():
        slno_val   = row.get(sl_col)
        date_val   = row.get(date_col)
        amount_val = row.get(amt_col)
        donor_val  = row.get(dno_col)
        mop_val    = row.get(mop_col)
        name_val   = row.get(name_col)
        addr_val   = row.get(addr_col)
        mob_val    = row.get(mob_col)

        dt  = parse_date_to_ts(date_val)
        amt = parse_amount(amount_val)
        dno = parse_donor_no(donor_val)
        mob = parse_mobile(mob_val)
        clean_name, pan = clean_name_and_pan(name_val)
        mode_id = classify_mode(mop_val)
        mode_desc = mop_val if mop_val is not None else ""

        issues = []
        if dt.date() == FALLBACK_DATE.date(): issues.append("Invalid Date -> 01-01-1900")
        if pd.isna(amt): issues.append("Invalid Amount")
        if pd.isna(dno): issues.append("Invalid Donor No")
        if mob == "9999999999": issues.append("Invalid Mobile")
        if mode_id == 100: issues.append("Unknown Mode -> 100")
        if issues:
            corrections.append({
                "Row No (source)": idx + 2,
                "SL.NO.": slno_val,
                "Issues": "; ".join(issues),
                "MODE OF PAYMENT": mop_val,
                "MODEID": mode_id,
                "NAME (original)": name_val,
                "NAME (parsed)": clean_name,
            })

        rows.append({
            "SL.NO.": slno_val,
            "DATE": dt,
            "AMOUNT": amt,
            "DONOR NO": dno,
            "MODE OF PAYMENT": mop_val,
            "MODEID": mode_id,
            "MODEDESC": mode_desc,
            "NAME": clean_name,
            "PAN No": pan if pan else PAN_DEFAULT,
            "ADDRESS": addr_val,
            "MOB NO": mob,
        })

    out_df = pd.DataFrame(rows)
    out_df["AMOUNT"] = pd.to_numeric(out_df["AMOUNT"], errors="coerce")
    out_df["DONOR NO"] = pd.to_numeric(out_df["DONOR NO"], errors="coerce").astype("Int64")

    # Sort by DATE (Oldest -> Newest)
    out_df.sort_values(by="DATE", ascending=True, kind="mergesort", inplace=True, ignore_index=True)

    # Write Excel with DATE shown as dd-mm-yyyy
    engine = "xlsxwriter"
    try:
        import xlsxwriter  # noqa
    except ImportError:
        engine = "openpyxl"

    with pd.ExcelWriter(out_xlsx, engine=engine) as writer:
        out_df.to_excel(writer, index=False, sheet_name="Parsed")
        if corrections:
            pd.DataFrame(corrections).to_excel(writer, index=False, sheet_name="Corrections")

        if engine == "xlsxwriter":
            book = writer.book
            ws = writer.sheets["Parsed"]
            date_col_idx = out_df.columns.get_loc("DATE")
            date_fmt = book.add_format({"num_format": DATE_DISPLAY_FMT})
            ws.set_column(date_col_idx, date_col_idx, 12, date_fmt)
        else:
            from openpyxl.utils import get_column_letter
            ws = writer.sheets["Parsed"]
            col_letter = get_column_letter(out_df.columns.get_loc("DATE") + 1)
            for row_idx in range(2, len(out_df) + 2):
                ws[f"{col_letter}{row_idx}"].number_format = "DD-MM-YYYY"

    # ---------- DB LOAD ----------
    conn = mysql.connector.connect(**DB_CFG)
    conn.autocommit = False
    cur = conn.cursor()

    donor_insert_sql = """
        INSERT INTO donors
            (donor_id, donor_name, donor_address, phone,
             pan_encrypted, pan_masked, pan_key_version,
             rm_user_id, is_active, createdat, updatedat)
        VALUES
            (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)
        ON DUPLICATE KEY UPDATE donor_id = donor_id
    """

    donation_insert_sql = """
        INSERT INTO donations
            (donor_id, branch_id, campaign_id, receipt_no, receipt_no_int,
             receipt_date, donation_amount, legacy_no_delete, notes,
             deleted_at, createdat, updatedat, payment_mode_id)
        VALUES
            (%s, %s, %s, %s, %s,
             %s, %s, %s, %s,
             NULL, %s, %s, %s)
    """

    # ✅ FIX: use iterrows() so we can access original column names with spaces/dots
    for _, r in out_df.iterrows():
        donor_no_val = r["DONOR NO"]
        donor_name = str(r["NAME"]).strip() if pd.notna(r["NAME"]) else ""

        if pd.isna(donor_no_val) or donor_name == "":
            continue  # skip rows without donor_id or donor_name

        donor_id = int(donor_no_val)
        phone = r["MOB NO"] if pd.notna(r["MOB NO"]) else None
        address = r["ADDRESS"] if pd.notna(r["ADDRESS"]) else None

        pan_plain = (str(r["PAN No"]).strip().upper() if pd.notna(r["PAN No"]) else "")
        pan_encrypted = pan_encrypt(pan_plain) if pan_plain else None
        pan_masked = pan_mask(pan_plain) if pan_plain else None

        cur.execute(
            donor_insert_sql,
            (
                donor_id, donor_name, address, phone,
                pan_encrypted, pan_masked, PAN_KEY_VERSION,
                3,  # rm_user_id
                1,  # is_active
                FIXED_TS, FIXED_TS,
            ),
        )

        receipt_no = str(r["SL.NO."]) if pd.notna(r["SL.NO."]) else None
        # try to get a numeric int version of receipt_no
        receipt_no_int = None
        if receipt_no:
            digits = re.sub(r"[^\d-]", "", receipt_no)
            if digits not in ("", "-"):
                try:
                    receipt_no_int = int(digits)
                except Exception:
                    receipt_no_int = None

        receipt_date = pd.Timestamp(r["DATE"]).date() if pd.notna(r["DATE"]) else FALLBACK_DATE.date()
        amount = float(r["AMOUNT"]) if pd.notna(r["AMOUNT"]) else 0.0
        modeid = int(r["MODEID"]) if pd.notna(r["MODEID"]) else None

        cur.execute(
            donation_insert_sql,
            (
                donor_id,
                1,                # branch_id
                2,                # campaign_id
                receipt_no,
                receipt_no_int,
                receipt_date,
                amount,
                None,             # legacy_no_delete
                "Data parsed from EXCEL PROGRAMME srinidhi",
                FIXED_TS,         # createdat
                FIXED_TS,         # updatedat
                modeid,
            ),
        )

    conn.commit()
    cur.close()
    conn.close()

    # Console summary
    total = len(out_df)
    n_date = sum(out_df["DATE"].dt.date == FALLBACK_DATE.date())
    n_amt  = out_df["AMOUNT"].isna().sum()
    n_dno  = out_df["DONOR NO"].isna().sum()
    n_mob  = (out_df["MOB NO"] == "9999999999").sum()
    n_mode = (out_df["MODEID"] == 100).sum()
    print(f"Done. Rows: {total} | Invalid Dates: {n_date} | Invalid Amounts: {n_amt} | "
          f"Invalid Donor Nos: {n_dno} | Invalid Mobiles: {n_mob} | Unknown Mode: {n_mode}")
    print(f"Wrote Excel: {out_xlsx} and loaded into DB: {DB_CFG['database']}")

def is_value_int(input_param):
    output_param = 0
    if isinstance(input_param, int):
        output_param = input_param
		
    return output_param
    
# ---------- Check Organization Id column data ----------
def check_organization_data(input_param):
    output_param = is_value_int(input_param)
    if (output_param == 0):
        return 1
    else:
        return output_param

# ---------- Check Branch Id column data ----------
def check_branch_data(input_param):
    output_param = is_value_int(input_param)
    if (output_param == 0):
        return 1
    else:
        return output_param

# ---------- Check Campaign Id column data ----------
def check_campaign_data(input_param):
    output_param = is_value_int(input_param)
    if (output_param == 0):
        return 1
    else:
        return output_param

# ---------- Check RM user Id column data ----------
def check_rm_user_data(input_param):
    output_param = is_value_int(input_param)
    if (output_param == 0):
        return 10
    else:
        return output_param

# ---------- Parse -> Excel -> DB ----------
def extract_transform_and_load(in_xlsx: Path, out_xlsx: Path):
    df = pd.read_excel(in_path, dtype=str)
    df.columns = [str(c).strip() for c in df.columns]
    organization_id_str = resolve_column("organization_id", df.columns)
    branch_id_str = resolve_column("branch_id", df.columns)
    campaign_id_str = resolve_column("campaign_id", df.columns)
    receipt_date_str = resolve_column("receipt_date", df.columns)
    donation_amount_str  = resolve_column("donation_amount", df.columns)
    notes_str = resolve_column("notes", df.columns)
    donor_name_str = resolve_column("donor_name", df.columns)
    donor_address_str = resolve_column("donor_address", df.columns)
    phone_str = resolve_column("phone", df.columns)
    rm_user_id_str = resolve_column("rm_user_id", df.columns)
    no_of_records = 0
    try:
        for idx, row in df.iterrows():
            organization_id_data = row.get(organization_id_str)
            branch_id_data = row.get(branch_id_str)
            campaign_id_data = row.get(campaign_id_str)
            receipt_date_data = row.get(receipt_date_str)
            donation_amount_data = row.get(donation_amount_str)
            notes_data = row.get(notes_str)
            donor_name_data = row.get(donor_name_str)
            donor_address_data = row.get(donor_address_str)
            phone_data = row.get(phone_str)
            rm_user_id_data = row.get(rm_user_id_str)

            organization_id = check_organization_data(organization_id_data)
            branch_id = check_branch_data(branch_id_data)
            campaign_id = check_campaign_data(campaign_id_data)
            receipt_date = parse_date_to_ts(receipt_date_data)
            donation_amount = parse_amount(donation_amount_data)
            notes = notes_data
            payment_mode_id = classify_mode(notes_data)
            donor_name, donor_pan = clean_name_and_pan(donor_name_data)
            donor_address = donor_address_data
            donor_phone = parse_mobile(phone_data)
            rm_user_id = check_rm_user_data(rm_user_id_data)

            # print(f"organization_id={organization_id}")
            # print(f"branch_id={branch_id}")
            # print(f"campaign_id={campaign_id}")
            # print(f"receipt_date={receipt_date}")
            # print(f"donation_amount={donation_amount}")
            # print(f"notes={notes}")
            # print(f"payment_mode_id={payment_mode_id}")
            # print(f"donor_name={donor_name}")
            # print(f"donor_pan={donor_pan}")
            # print(f"donor_address={donor_address}")
            # print(f"donor_phone={donor_phone}")
            # print(f"rm_user_id={rm_user_id}")
            no_of_records = no_of_records + 1
            donor_id_from_db = find_existing_donor(donor_name, donor_phone)
            # print(f"record no={no_of_records}")
            # print(f"donor_id_from_db={donor_id_from_db}")
            # print(f"    ")
            donor_id, donation_id = upsert_donor_and_insert_donation(
                organization_id,
                donor_name,
                donor_address,
                donor_phone,
                donor_pan,
                rm_user_id,
                branch_id,
                campaign_id,
                receipt_date,
                donation_amount,
                notes,
                payment_mode_id
            )
            print(f"    ")
            print(f"record no  ={no_of_records}")
            print(f"donor_id   ={donor_id}")
            print(f"donation_id={donation_id}")
            print(f"    ")
    except Exception as err:
        print(f"error ocurred in {no_of_records} line. Please check.{err}")

def find_existing_donor(donor_name: str, donor_phone: str | None) -> int:
    """
    Returns donor_id if a matching donor exists, else 0.

    Matching order:
      1) donor_name + phone (if phone provided and not placeholder "9999999999")
      2) donor_name only

    Assumes MySQL default case-insensitive collation for donor_name equality.
    """
    import re
    import mysql.connector

    PLACEHOLDER_PHONE = "9999999999"

    # Clean inputs
    name = (donor_name or "").strip()
    phone = (donor_phone or "").strip()

    if not name:
        return 0  # cannot match without a name

    # Build checks in priority order
    checks = []

    if phone and phone != PLACEHOLDER_PHONE:
        checks.append(
            (
                "SELECT donor_id FROM donors "
                "WHERE donor_name = %s AND phone = %s LIMIT 1",
                (name, phone),
            )
        )

    # Fallback: name-only match
    checks.append(
        (
            "SELECT donor_id FROM donors "
            "WHERE donor_name = %s LIMIT 1",
            (name,),
        )
    )

    conn = None
    try:
        conn = mysql.connector.connect(**DB_CFG)
        cur = conn.cursor()
        for sql, params in checks:
            cur.execute(sql, params)
            row = cur.fetchone()
            if row and row[0]:
                return int(row[0])
        return 0
    except mysql.connector.Error:
        # On DB error, fail safe to "not found"
        return 0
    finally:
        try:
            if cur: cur.close()
        except Exception:
            pass
        try:
            if conn and conn.is_connected(): conn.close()
        except Exception:
            pass

# ---------- Upsert donor + insert donation ----------
def upsert_donor_and_insert_donation(
    organization_id: int,
    donor_name: str,
    donor_address: str | None,
    donor_phone: str | None,
    donor_pan: str | None,
    rm_user_id: int | None,
    branch_id: int,
    campaign_id: int,
    receipt_date: str,         # 'YYYY-MM-DD' or 'YYYY-MM-DD HH:MM:SS'
    donation_amount: float,
    notes: str | None,
    payment_mode_id: int | None,
) -> tuple[int, int]:
    """
    Ensures donor exists, then inserts a donation.
    Returns (donor_id, donation_id).
    - createdat/updatedat are set to today's date in 'YYYY-MM-DD' format.
    - pan_encrypted/pan_masked/pan_key_version follow your PHP logic.
    """
    # Normalize inputs
    donor_name = (donor_name or "").strip()
    donor_address = (donor_address or "").strip() or None
    donor_phone = (donor_phone or "").strip() or None
    donor_pan = (donor_pan or "").strip().upper() or None
    notes = (notes or "").strip() or None

    if not donor_name:
        raise ValueError("donor_name is required")

    # Compute PAN fields per rules
    pan_valid = bool(_PAN_RE.fullmatch(donor_pan or ""))
    if donor_pan and not pan_valid:
        raise RuntimeError("Please enter a valid PAN (e.g., ABCDE1234F).")

    pan_encrypted = None
    pan_masked = None
    pan_key_version = 'v1'
    if pan_valid and donor_pan != PLACEHOLDER_PAN:
        pan_encrypted = pan_encrypt(donor_pan, "v1")
        pan_masked = pan_mask(donor_pan)
        pan_key_version = "v1"

    # Find or create donor
    donor_id = find_existing_donor(donor_name, donor_phone)
    today_str = datetime.now().strftime("%Y-%m-%d")
    is_active = 1

    conn = cur = None
    try:
        conn = mysql.connector.connect(**DB_CFG)
        conn.start_transaction()
        cur = conn.cursor()

        if donor_id == 0:
            insert_sql = (
                "INSERT INTO donors "
                "(donor_name, donor_address, phone, pan_encrypted, pan_masked, pan_key_version, "
                " rm_user_id, is_active, createdat, updatedat, organization_id) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)"
            )
            cur.execute(
                insert_sql,
                (
                    donor_name,
                    donor_address,
                    None if (donor_phone == PLACEHOLDER_PHONE) else donor_phone,
                    pan_encrypted,
                    pan_masked,
                    pan_key_version,
                    rm_user_id,
                    is_active,
                    today_str,
                    today_str,
                    organization_id,
                ),
            )
            donor_id = cur.lastrowid

        # Insert donation (assumes columns exist as named)
        donation_sql = (
            "INSERT INTO donations "
            "(donor_id, organization_id, branch_id, campaign_id, receipt_date, donation_amount, notes, payment_mode_id) "
            "VALUES (%s,%s,%s,%s,%s,%s,%s,%s)"
        )
        cur.execute(
            donation_sql,
            (
                int(donor_id),
                int(organization_id),
                int(branch_id),
                int(campaign_id),
                receipt_date,              # let MySQL parse DATETIME/DATE string
                float(donation_amount),
                notes,
                payment_mode_id,
            ),
        )
        donation_id = cur.lastrowid

        conn.commit()
        return int(donor_id), int(donation_id)

    except Exception:
        if conn:
            try: conn.rollback()
            except Exception: pass
        raise
    finally:
        try:
            if cur: cur.close()
        except Exception: pass
        try:
            if conn and conn.is_connected(): conn.close()
        except Exception: pass

# ---------- CLI ----------
if __name__ == "__main__":
    if len(sys.argv) != 3:
        print("Usage: python parse_donations.py <input.xlsx> <output.xlsx>")
        sys.exit(1)
    in_path = Path(sys.argv[1])
    out_path = Path(sys.argv[2])
    extract_transform_and_load(in_path, out_path)    
