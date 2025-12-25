  <!-- Donate -->
    <!-- Contact Section -->
    <section id="contact" class="contact section">
      <!-- Section Title -->
      <div class="container section-title">
        <h2>Do you feel like donating?</h2>
        <p>You can scan the QR Code to pay from your UPI app</p>
      </div><!-- End Section Title -->

      <div class="container">

        <div class="row gy-5 gx-lg-5">

          <div class="col-lg-4">

            <div class="info">
              <h3>Scan to Pay</h3>
              <div class="info-item d-flex" style="text-align: center">
                <div class="text-center">                  
				          <img
            src="assets/img/payment/PaymentQRCodeBSS.png"
            class="img-fluid"
            alt=""
          />
                </div>

              </div><!-- End Info Item -->
                              <p style="text-align: justify;">Every contribution helps us make a difference — thank you for your kindness.</p>
              <p>Kindly use the form to send us your Name, Phone Pan Number and the Amount you have so kindly donated so that we can send you a receipt and a thank you note.</p>

            </div>

          </div>

          <div class="col-lg-8">
<form
  id="contactForm"
  action="contact_send.php"
  method="post"
  role="form"
  class="php-email-form"
  autocomplete="off"
>
  <!-- Honeypot (leave empty) -->
  <input
    type="text"
    name="_hp"
    tabindex="-1"
    autocomplete="off"
    style="position:absolute;left:-9999px;height:0;width:0;padding:0;border:0"
    aria-hidden="true"
  />

  <div class="row">
    <div class="col-md-6 form-group">
      <label for="name" class="form-label visually-hidden">Your Name</label>
      <input
        type="text"
        name="name"
        class="form-control"
        id="name"
        placeholder="Your Name"
        required
        minlength="2"
      />
    </div>

    <div class="col-md-6 form-group mt-3 mt-md-0">
      <label for="email" class="form-label visually-hidden">Your Email</label>
      <input
        type="email"
        class="form-control"
        name="email"
        id="email"
        placeholder="Your Email (optional)"
      />
    </div>
  </div>

  <div class="row mt-3">
    <div class="col-md-6 form-group">
      <label for="phone" class="form-label visually-hidden">Your Phone</label>
      <input
        type="tel"
        class="form-control"
        name="phone"
        id="phone"
        placeholder="Your Phone"
        required
        pattern="^[6-9]\d{9}$"
        title="Enter a 10-digit Indian mobile number starting with 6–9"
        inputmode="numeric"
      />
    </div>

    <div class="col-md-6 form-group mt-3 mt-md-0">
      <label for="amount" class="form-label visually-hidden">Donation Amount</label>
      <input
        type="number"
        class="form-control"
        name="amount"
        id="amount"
        placeholder="Donation Amount (₹)"
        required
        min="1"
        step="1"
        inputmode="numeric"
      />
    </div>
  </div>

  <div class="row mt-3">
    <div class="col-md-6 form-group">
      <label for="pan" class="form-label visually-hidden">PAN Number</label>

      <!-- PAN as password with eye toggle -->
      <div class="input-group">
        <input
          type="password"
          class="form-control"
          name="pan"
          id="pan"
          placeholder="PAN Number (e.g., ABCDE1234F)"
          required
          pattern="^[A-Z]{5}[0-9]{4}[A-Z]$"
          title="PAN format: 5 letters, 4 digits, 1 letter (e.g., ABCDE1234F)"
          maxlength="10"
          oninput="this.value=this.value.toUpperCase()"
          autocomplete="new-password"
        />
        <button
          type="button"
          class="btn btn-outline-secondary"
          id="togglePan"
          aria-label="Show PAN"
          tabindex="0"
        >
          <!-- simple eye icon (no external libs required) -->
          <span id="eyeOpen" aria-hidden="true">👁️</span>
          <span id="eyeClosed" aria-hidden="true" style="display:none">🙈</span>
        </button>
      </div>
    </div>

    <div class="col-md-6 form-group mt-3 mt-md-0">
      <label for="message" class="form-label visually-hidden">Message</label>
      <textarea
        class="form-control"
        name="message"
        id="message"
        placeholder="Message (optional)"
        rows="2"
      ></textarea>
    </div>
  </div>

  <div class="my-3">
    <div class="loading">Loading</div>
    <div class="error-message"></div>
    <div class="sent-message">Thank you! Your message has been sent.</div>
  </div>

  <div class="text-center">
    <button type="submit" id="submitBtn">Submit</button>
  </div>
</form>

        </div><!-- End Contact Form -->

        </div>

      </div>

    </section><!-- /Contact Section -->
  <!-- /Donate Section -->
<script>
  // PAN eye toggle
  (function () {
    const pan = document.getElementById('pan');
    const btn = document.getElementById('togglePan');
    const eyeOpen = document.getElementById('eyeOpen');
    const eyeClosed = document.getElementById('eyeClosed');
    btn.addEventListener('click', function () {
      const isPwd = pan.getAttribute('type') === 'password';
      pan.setAttribute('type', isPwd ? 'text' : 'password');
      eyeOpen.style.display = isPwd ? 'none' : '';
      eyeClosed.style.display = isPwd ? '' : 'none';
      btn.setAttribute('aria-label', isPwd ? 'Hide PAN' : 'Show PAN');
      pan.focus();
    });
  })();

  // Disable on submit, then re-enable when php-email-form shows success/error
  (function () {
    const form = document.getElementById('contactForm');
    const btn  = document.getElementById('submitBtn');
    if (!form || !btn) return;

    const revert = () => {
      if (!btn.disabled) return;
      btn.disabled = false;
      btn.innerHTML = btn.dataset.originalText || 'Submit';
    };

    form.addEventListener('submit', function () {
      btn.disabled = true;
      btn.dataset.originalText = btn.innerHTML;
      btn.innerHTML = 'Submitting…';
    });

    // Observe the php-email-form status area for changes
    const statusWrap = form.querySelector('.my-3');
    const sentBox    = statusWrap?.querySelector('.sent-message');
    const errorBox   = statusWrap?.querySelector('.error-message');

    const observer = new MutationObserver(() => {
      // Success becomes visible (php-email-form toggles display or adds d-block)
      if (sentBox && (sentBox.classList.contains('d-block') ||
                      getComputedStyle(sentBox).display !== 'none')) {
        revert();
      }
      // Error text appears
      if (errorBox && errorBox.textContent.trim() !== '') {
        revert();
      }
    });

    if (statusWrap) {
      observer.observe(statusWrap, {
        subtree: true,
        childList: true,
        attributes: true,
        characterData: true
      });
    }

    // Safety: if something navigates away and the button is still disabled
    window.addEventListener('beforeunload', revert);
  })();
</script>
