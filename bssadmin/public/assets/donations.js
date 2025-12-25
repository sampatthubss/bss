// donations.js — Locate Donor + Kind Items
(function () {
  const $q = document.getElementById("locate_query");
  const $btn = document.getElementById("btnLocate");
  const $clear = document.getElementById("btnClearLocate");
  const $hint = document.getElementById("donor_locate_hint");

  if (!$btn || !$q) return; // page may not have locate UI

  function showHint(msg, type) {
    if (!$hint) return;
    $hint.textContent = msg || "";
    $hint.classList.remove("text-danger", "text-muted", "text-success");
    $hint.classList.add(type ? "text-" + type : "text-muted");
  }
  function clearHintOnNextType() {
    if (!$q || !$hint) return;
    const handler = () => {
      showHint("");
      $q.removeEventListener("input", handler);
    };
    $q.addEventListener("input", handler, { once: true });
  }

  function fillDonorFields(d) {
    const idEl = document.getElementById("donor_id");
    const nameEl = document.getElementById("donor_name");
    const phEl = document.getElementById("phone");
    const addrEl = document.getElementById("address");
    const rmSel = document.getElementById("rm_user_id");
    const panEl = document.getElementById("pan");
    const panHint = document.getElementById("pan_onfile_hint");

    if (idEl) idEl.value = d.donor_id || "";
    if (nameEl) nameEl.value = d.donor_name || "";
    if (phEl) phEl.value = d.phone || "";
    if (addrEl) addrEl.value = d.address || "";

    // Select RM if present; if the option doesn't exist, do nothing.
    if (rmSel && d.rm_user_id) {
      const val = String(d.rm_user_id);
      const opt = Array.from(rmSel.options).find(
        (o) => String(o.value) === val
      );
      if (opt) {
        rmSel.value = val;
        rmSel.dispatchEvent(new Event("change", { bubbles: true }));
      }
    }

    // Show masked PAN as a hint; keep the actual input empty in Add mode
    if (panEl) panEl.value = "";
    if (panHint) panHint.textContent = d.pan ? "PAN on file: " + d.pan : "";

    if (typeof window.validateDonorName === "function")
      window.validateDonorName();
    if (typeof window.validatePhone === "function") window.validatePhone();
  }

  async function locate() {
    const q = ($q.value || "").trim();

    // If the picker modal exists, open it directly and skip inline fetch/hints.
    const hasPicker =
      typeof window.pickDonor === "function" &&
      document.getElementById("donorPickerModal") &&
      document.getElementById("dp_tbody");

    if (hasPicker) {
      if ($hint) {
        $hint.textContent = "";
        $hint.classList.remove("text-danger", "text-success", "text-muted");
      }
      window.pickDonor(function (d) {
        fillDonorFields(d);
        if ($hint) {
          $hint.textContent = "Donor selected.";
          $hint.classList.add("text-success");
        }
      }, q); // 👈 pass initial query into modal so it auto-searches
      return;
    }

    // Fallback inline flow (only used if no modal on the page)
    if (!q) {
      showHint("Type name / phone / PAN / Aadhaar and click Locate.", "muted");
      clearHintOnNextType();
      return;
    }
    showHint("Searching…", "muted");

    try {
      const url =
        "/api/donors_search.php?q=" +
        encodeURIComponent(q) +
        "&limit=10&offset=0";
      const r = await fetch(url, { headers: { Accept: "application/json" } });
      const ct = r.headers.get("content-type") || "";

      if (!r.ok || !ct.includes("application/json")) {
        const txt = await r.text().catch(() => "(no body)");
        console.error("donors_search failed:", r.status, txt);
        showHint("Search failed. Please try again.", "danger");
        clearHintOnNextType();
        return;
      }

      const list = await r.json();

      if (!Array.isArray(list) || list.length === 0) {
        showHint("No donors matched. Enter details as new donor.", "danger");
        clearHintOnNextType();
        return;
      }
      if (list.length === 1) {
        fillDonorFields(list[0]);
        showHint("Matched and filled from existing donor.", "success");
        clearHintOnNextType();
        return;
      }

      const names = list
        .slice(0, 5)
        .map((d) => d.donor_name)
        .filter(Boolean)
        .join(", ");
      showHint(
        "Multiple matches found. Refine your search" +
          (names ? " (e.g., " + names + ")" : "") +
          ".",
        "danger"
      );
      clearHintOnNextType();
    } catch (e) {
      console.error(e);
      showHint("Search failed. Please try again.", "danger");
      clearHintOnNextType();
    }
  }

  $btn.addEventListener("click", locate);
  $q.addEventListener("keydown", function (ev) {
    if (ev.key === "Enter") {
      ev.preventDefault();
      locate();
    }
  });
  $clear?.addEventListener("click", function () {
    $q.value = "";
    showHint("");
    const idEl = document.getElementById("donor_id");
    const nameEl = document.getElementById("donor_name");
    const phEl = document.getElementById("phone");
    if (idEl) idEl.value = "";
    if (nameEl) nameEl.value = "";
    if (phEl) phEl.value = "";
  });
})();

(function () {
  // Kind items toggling
  const KIND_NAME = "Kind";
  const pm = document.getElementById("payment_mode_id");
  const amt = document.getElementById("donation_amount");
  const wrap = document.getElementById("kindItemsWrap");
  const list = document.getElementById("kindItemsList");
  const tpl = document.getElementById("kindItemRowTpl");
  const add = document.getElementById("addKindItem");
  if (!pm || !amt || !wrap || !tpl) return;

  function currentIsKind() {
    const opt = pm.options[pm.selectedIndex];
    const isKindByName =
      opt && opt.text.trim().toLowerCase() === KIND_NAME.toLowerCase();
    const hasPrefill = !!window.KIND_PREFILL;
    return isKindByName || hasPrefill;
  }
  function setKind(on) {
    if (on) {
      if (amt) {
        amt.value = "0.00";
        amt.setAttribute("readonly", "readonly");
      }
      wrap.classList.remove("d-none");
      if (!list.querySelector(".kind-row")) addRow();
    } else {
      if (amt) amt.removeAttribute("readonly");
      wrap.classList.add("d-none");
    }
  }
  function addRow() {
    list.appendChild(tpl.content.cloneNode(true));
  }

  pm.addEventListener("change", () => setKind(currentIsKind()));
  add && add.addEventListener("click", addRow);
  list.addEventListener("click", (e) => {
    if (e.target.classList.contains("removeKindItem")) {
      e.target.closest(".kind-row")?.remove();
    }
  });

  setKind(currentIsKind());
})();
