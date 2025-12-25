<?php
define('APP_RUNNING', true);
include __DIR__ . '/header.php';
?>

<!-- Contact Us Page -->
<section class="contact section">
  <div class="container section-title">
    <h2>Contact Us</h2>
    <p>If you have a question or want to get in touch, send us a message.</p>
  </div>

  <div class="container">
    <div class="row gy-5 gx-lg-5">
      <!-- LHS: Org info -->
      <div class="col-lg-4">
        <div class="info">
          <h3>Get in touch</h3>

          <div class="info-item d-flex">
            <i class="bi bi-geo-alt flex-shrink-0"></i>
            <div>
              <h4>Address</h4>
              <p>
                <strong>Bhagavad Sankirtana Samstha (BSS)</strong><br/>
                170, 7th main, 5th 'A' cross, <br/>Doddakallasandra, 1st stage, Narayana Nagar,<br/> Behind 'Value Plus' apartments, Bengaluru 560 062
              </p>
            </div>
          </div>

          <div class="info-item d-flex">
            <i class="bi bi-telephone flex-shrink-0"></i>
            <div>
              <h4>Phone</h4>
              <p>+91-9945700133 / 9845539270</p>
            </div>
          </div>

          <div class="info-item d-flex">
            <i class="bi bi-envelope flex-shrink-0"></i>
            <div>
              <h4>Email</h4>
              <p>sampatthubss@gmail.com</p>
            </div>
          </div>

          <p class="mt-3" style="text-align:justify;">
            We respect your privacy and will use your details only to respond to your query.
          </p>
        </div>
      </div>

      <!-- RHS: Contact form -->
      <div class="col-lg-8">
        <form
          id="contactUsForm"
          action="contact_us_send.php"
          method="post"
          role="form"
          class="php-email-form"
          autocomplete="off"
          novalidate
        >
          <!-- Honeypot -->
          <input type="text" name="_hp" tabindex="-1" autocomplete="off"
                 style="position:absolute;left:-9999px;height:0;width:0;padding:0;border:0" aria-hidden="true"/>

          <div class="row">
            <div class="col-md-6 form-group">
              <label for="cu_name" class="form-label visually-hidden">Your Name</label>
              <input type="text" name="name" class="form-control" id="cu_name"
                     placeholder="Your Name *" required minlength="2">
            </div>

            <div class="col-md-6 form-group mt-3 mt-md-0">
              <label for="cu_email" class="form-label visually-hidden">Your Email</label>
              <input type="email" class="form-control" name="email" id="cu_email"
                     placeholder="Your Email (optional)">
            </div>
          </div>

          <div class="row mt-3">
            <div class="col-md-6 form-group">
              <label for="cu_phone" class="form-label visually-hidden">Your Phone</label>
              <input type="tel" class="form-control" name="phone" id="cu_phone"
                     placeholder="Your Phone (optional)"
                     pattern="^[6-9]\d{9}$"
                     title="Enter a 10-digit Indian mobile number starting with 6–9"
                     inputmode="numeric">
              <small class="text-muted">Provide Email or Phone (at least one).</small>
            </div>

            <div class="col-md-6 form-group mt-3 mt-md-0">
              <label for="cu_subject" class="form-label visually-hidden">Subject</label>
              <input type="text" class="form-control" name="subject" id="cu_subject"
                     placeholder="Subject (optional)">
            </div>
          </div>

          <div class="mt-3 form-group">
            <label for="cu_message" class="form-label visually-hidden">Message</label>
              <textarea class="form-control" name="message" id="cu_message" placeholder="Your Message *" rows="5" required maxlength="2000"></textarea>
              <small id="msgCount" class="text-muted">0 / 2000</small>
          </div>

          <div class="my-3">
            <div class="loading">Loading</div>
            <div class="error-message"></div>
            <div class="sent-message">Thank you! Your message has been sent.</div>
          </div>

          <div class="text-center">
            <button type="submit" id="cu_submitBtn">Contact Us</button>
          </div>
        </form>
      </div>
    </div>

    <!-- Maps -->
    <div class="row mt-5 gy-4">
      <!-- Sampatthu branch (address-based embed) -->
      <div class="col-12 col-lg-6">
        <h5 class="mb-3">Sampatthu (Head Office)</h5>
        <div class="ratio ratio-4x3 rounded overflow-hidden shadow-sm">
          <iframe
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
            style="border:0;"
            allowfullscreen
            src="https://www.google.com/maps?q=No%20170%2C%207th%20Main%2C%205th%20Cross%20Rd%2C%20Raghuvanahalli%2C%20Bangalore%20City%20Municipal%20Corporation%20Layout%2C%20Bengaluru%2C%20Karnataka%20560062&z=17&output=embed">
          </iframe>
        </div>
      </div>

      <!-- Santvana branch (lat/lng embed) -->
      <div class="col-12 col-lg-6">
        <h5 class="mb-3">Santvana</h5>
        <div class="ratio ratio-4x3 rounded overflow-hidden shadow-sm">
          <iframe
            loading="lazy"
            referrerpolicy="no-referrer-when-downgrade"
            style="border:0;"
            allowfullscreen
            src="https://www.google.com/maps?q=12.7752578,77.4843467&z=17&output=embed">
          </iframe>
        </div>
      </div>
    </div>
  </div>
</section>

<script>
// Require Email OR Phone on the client
(function () {
  const form  = document.getElementById('contactUsForm');
  const email = document.getElementById('cu_email');
  const phone = document.getElementById('cu_phone');
  const nameI = document.getElementById('cu_name');
  const msg   = document.getElementById('cu_message');
  const btn   = document.getElementById('cu_submitBtn');

  if (!form) return;

  const hasAnyContact = () =>
    (email.value && email.validity.valid) || (phone.value && phone.checkValidity());

  form.addEventListener('submit', function (e) {
    // Quick client-side guard
    if (!nameI.value.trim() || !msg.value.trim() || !hasAnyContact()) {
      e.preventDefault();
      const err = form.querySelector('.error-message');
      if (err) {
        err.textContent = 'Please fill Name, Message, and at least one valid contact (Email or Phone).';
      }
      return;
    }
    // Disable button while submitting
    btn.disabled = true;
    btn.dataset.originalText = btn.innerHTML;
    btn.innerHTML = 'Submitting…';
  });

  // When php-email-form toggles results, re-enable button
  const statusWrap = form.querySelector('.my-3');
  const sentBox    = statusWrap?.querySelector('.sent-message');
  const errorBox   = statusWrap?.querySelector('.error-message');

  const revert = () => {
    if (btn.disabled) {
      btn.disabled = false;
      btn.innerHTML = btn.dataset.originalText || 'Contact Us';
    }
  };

  const observer = new MutationObserver(() => {
    if (sentBox && (sentBox.classList.contains('d-block') || getComputedStyle(sentBox).display !== 'none')) {
      revert();
      form.reset();
    }
    if (errorBox && errorBox.textContent.trim() !== '') {
      revert();
    }
  });

  if (statusWrap) {
    observer.observe(statusWrap, {subtree: true, childList: true, attributes: true, characterData: true});
  }
})();
(function () {
  const ta = document.getElementById('cu_message');
  const cnt = document.getElementById('msgCount');
  if (!ta || !cnt) return;
  const max = parseInt(ta.getAttribute('maxlength') || '2000', 10);
  const update = () => { cnt.textContent = `${ta.value.length} / ${max}`; };
  ta.addEventListener('input', update);
  update();
})();
</script>

<?php include __DIR__ . '/footer.php'; ?>
