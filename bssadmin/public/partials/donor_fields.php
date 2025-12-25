<?php
// expects: $mode, $data, $rms, $ro, $dis
?>
<div class="card shadow-sm">
  <div class="card-header bg-light fw-semibold">Donor Information</div>
  <div class="card-body">
    <div class="mb-2">
      <label class="form-label label-req">Name</label>
      <input
        class="form-control"
        name="donor_name"
        id="donor_name"
        maxlength="150"
        required<?= $ro ?>
        value="<?= h($data['donor_name'] ?? '') ?>"
        pattern="^(?=.*[A-Za-z])[A-Za-z0-9 .,'&()/-]{2,150}$"
        oninput="validateDonorName()"
      >
      <div class="invalid-feedback" id="donor_name_err">
        Please enter a valid name (letters/numbers/spaces .,'&()/- allowed; 2–150 chars; must include a letter).
      </div>
    </div>

    <div class="row g-2">
      <div class="col-6">
        <label class="form-label label-req">Phone</label>
        <input
          class="form-control"
          name="phone"
          id="phone"
          inputmode="tel"
          maxlength="16"
          required<?= $ro ?>
          value="<?= h($data['phone'] ?? '') ?>"
          pattern="^\+?\d{7,15}$"
          oninput="validatePhone()"
        >
        <div class="invalid-feedback" id="phone_err">
          Enter a valid phone: 7–15 digits, optional leading “+”.
        </div>
      </div>

      <div class="col-6">
        <label class="form-label">PAN</label>
        <div class="input-group has-validation">
          <input
            class="form-control"
            type="password"
            name="pan"
            id="pan"
            inputmode="text"
            autocomplete="new-password"
            placeholder="<?= $mode==='edit' ? 'Leave blank to keep existing' : '' ?>"<?= $ro ?>
            pattern="^[A-Z]{5}[0-9]{4}[A-Z]$"
            oninput="this.value=this.value.toUpperCase(); validatePAN();"
          >
          <?php if ($mode !== 'view'): ?>
            <button class="btn btn-outline-secondary" type="button" id="togglePan" tabindex="-1" aria-label="Show/Hide PAN">
              <i class="bi bi-eye"></i>
            </button>
          <?php endif; ?>
          <div class="invalid-feedback" id="pan_err">PAN must be 10 chars: AAAAA9999A.</div>
        </div>
        <div class="form-text" id="pan_onfile_hint"></div>
        <?php if ($mode==='edit'): ?>
          <div class="form-text">Leave blank to keep existing PAN.</div>
        <?php endif; ?>
      </div>
    </div>

    <div class="row g-2 mt-1">
      <div class="col-6">
        <label class="form-label">Aadhaar</label>
        <input class="form-control" name="aadhaar_number" id="aadhaar_number"
               inputmode="numeric" maxlength="14" placeholder="1234 5678 9012" <?= $ro ?>
               oninput="aadhaarMaskAndValidate(this)">
        <div class="form-text">Stored encrypted; displayed masked as xxxx-xxxx-1234.</div>
        <div class="invalid-feedback" id="aadhaar_err">Enter 12 digits (e.g., 1234 5678 9012).</div>
      </div>
      <div class="col-6">
        <label class="form-label label-req">Address</label>
        <textarea class="form-control" name="address" id="address" rows="3" required<?= $ro ?>><?= h($data['address'] ?? '') ?></textarea>
      </div>
    </div>

    <div class="mt-2">
      <label class="form-label">Regional Manager</label>
      <div class="input-group">
        <select class="form-select" name="rm_user_id" id="rm_user_id"<?= $dis ?>>
          <option value="">— Assign RM —</option>
          <?php foreach(($rms ?? []) as $rm): ?>
            <option value="<?= (int)$rm['user_id'] ?>" <?= (string)($data['rm_user_id'] ?? '')===(string)$rm['user_id']?'selected':'' ?>>
              <?= h($rm['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
          <button class="btn btn-outline-secondary" type="button" id="btnQuickAddRM" data-bs-toggle="modal" data-bs-target="#quickAddRmModal">
            <i class="bi bi-plus-lg"></i>
          </button>
      </div>
    </div>
  </div>
</div>
