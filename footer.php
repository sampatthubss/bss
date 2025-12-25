    </main>

    <footer id="footer" class="footer dark-background">
      <div class="footer-top">
        <div class="container">
          <div class="row gy-4">
            <!-- Existing left column -->
            <div class="col-lg-4 col-md-6 footer-about">
              <a href="index.html" class="logo d-flex align-items-center">
                <img src="assets/img/logo/logo-min.png" alt="BSS" />
                <span class="sitename">Bharath Seva Sangh</span>
              </a>
              <div class="footer-contact pt-3">
                <p>170, 7th main, 5th 'A' cross, Doddakallasandra, 1st stage, Narayana Nagar, Behind 'Value Plus' apartments, Bengaluru 560 062</p>
                <p class="mt-3">
                  <strong>Phone:</strong> <span>9945700133 / 9845539270</span>
                </p>
                <p><strong>Email:</strong> <span>sampatthubss@gmail.com</span></p>
              </div>
            </div>

            <!-- NEW: right-side QR column -->
            <div class="col-lg-4 col-md-6 ms-lg-auto">
              <!--<h5 class="text-white mb-3">Scan to open our locations</h5>-->

              <div class="d-flex gap-3">

                <!-- Branch 1 -->
                <!--<a class="qr-card text-decoration-none" target="_blank" rel="noopener"-->
                <!--  href="https://maps.app.goo.gl/gHefGFBjWpSARNsf6" aria-label="Open Branch 1 in Google Maps">-->
                <!--  <div class="qr-box">-->
                <!--    <div id="qr1" class="qr-img" style="width:128px;height:128px;"></div>-->
                <!--  </div>-->
                <!--  <small class="d-block text-center mt-2 text-white-50">Sampatthu</small>-->
                <!--</a>-->

                <!-- Branch 2 -->
                <!--<a class="qr-card text-decoration-none" target="_blank" rel="noopener"-->
                <!--  href="https://www.google.com/maps?q=12.7752578,77.4843467&z=17&hl=en" aria-label="Open Branch 2 in Google Maps">-->
                <!--  <div class="qr-box">-->
                <!--    <div id="qr2" class="qr-img" style="width:128px;height:128px;"></div>-->
                <!--  </div>-->
                <!--  <small class="d-block text-center mt-2 text-white-50">Santvana</small>-->
                <!--</a>-->

              </div>

              <!--<noscript>-->
              <!--  <div class="mt-3">-->
              <!--    <a class="text-white-50 d-block" target="_blank" rel="noopener" href="https://maps.app.goo.gl/gHefGFBjWpSARNsf6">Open Branch 1 (link)</a>-->
              <!--    <a class="text-white-50 d-block" target="_blank" rel="noopener" href="https://www.google.com/maps?q=12.7752578,77.4843467&z=17&hl=en">Open Branch 2 (link)</a>-->
              <!--  </div>-->
              <!--</noscript>-->
            </div>
            <!-- /NEW -->
          </div>
        </div>
      </div>

      <div class="copyright text-center">
        <div
          class="container d-flex flex-column flex-lg-row justify-content-center justify-content-lg-between align-items-center"
        >
          <div
            class="d-flex flex-column align-items-center align-items-lg-start"
          >
            <div>
              <p class="mb-1">©Bharath Seva Sangh. All rights reserved.</p>
              <p class="mb-0 text-white-50">Designed & Developed by <a href="https://www.anakalitha.org" target="_blank" class="text-white">Anakalitha</a></p>
            </div>
          </div>

          <div class="social-links order-first order-lg-last mb-3 mb-lg-0">
            <a href=""><i class="bi bi-twitter-x"></i></a>
            <a href=""><i class="bi bi-facebook"></i></a>
            <a href=""><i class="bi bi-instagram"></i></a>
            <a href=""><i class="bi bi-linkedin"></i></a>
          </div>
        </div>
      </div>
    </footer>

    <!-- Scroll Top -->
    <a
      href="#"
      id="scroll-top"
      class="scroll-top d-flex align-items-center justify-content-center"
      ><i class="bi bi-arrow-up-short"></i
    ></a>

    <!-- Preloader -->
    <div id="preloader"></div>

    <!-- Vendor JS Files -->
    <script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="assets/vendor/php-email-form/validate.js"></script>
    <script src="assets/vendor/aos/aos.js"></script>
    <script src="assets/vendor/swiper/swiper-bundle.min.js"></script>
    <script src="assets/vendor/glightbox/js/glightbox.min.js"></script>

    <!-- Lightweight QR generator (no server needed) -->
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
  // --- Contact form toast watcher (your existing code) ---
  const form = document.querySelector('.php-email-form');
  if (form) {
    const Toast = window.bootstrap?.Toast;
    const successToast = document.getElementById('toastSuccess') ? new Toast(document.getElementById('toastSuccess')) : null;
    const errorToast   = document.getElementById('toastError')   ? new Toast(document.getElementById('toastError'))   : null;
    const successBody  = document.getElementById('toastSuccessBody');
    const errorBody    = document.getElementById('toastErrorBody');
    const wrap    = form.querySelector('.my-3');
    const loading = form.querySelector('.loading');
    const sentBox = form.querySelector('.sent-message');
    const errBox  = form.querySelector('.error-message');
    const submit  = form.querySelector('button[type="submit"]');
    const isLoadingShown = () => loading && getComputedStyle(loading).display !== 'none';
    function watchFinish() {
      let done = false;
      const obs = new MutationObserver(() => {
        if (done) return;
        if (!isLoadingShown()) {
          done = true;
          obs.disconnect();
          const errText  = (errBox  ? errBox.textContent.trim()  : '');
          const sentText = (sentBox ? sentBox.textContent.trim() : '');
          if (submit) submit.disabled = false;
          if (errText) {
            if (errorBody)   errorBody.textContent   = errText;
            if (errorToast)  errorToast.show();
          } else {
            if (successBody) successBody.textContent = sentText || 'Thank you! Your message has been sent.';
            if (successToast) successToast.show();
            try { form.reset(); } catch(e){}
          }
        }
      });
      if (wrap) obs.observe(wrap, { attributes: true, subtree: true, childList: true, characterData: true, attributeFilter: ['style','class'] });
      setTimeout(() => { try { obs.disconnect(); } catch(e){} }, 30000);
    }
    form.addEventListener('submit', function () {
      try { successToast?.hide(); errorToast?.hide(); } catch(e){}
      if (loading) loading.style.display = '';
      if (submit)  submit.disabled = true;
      watchFinish();
    });
  }

  // --- QR Code generation (NEW, using qrcodejs) ---
  const targets = [
    { id: 'qr1', url: 'https://maps.app.goo.gl/gHefGFBjWpSARNsf6' },
    { id: 'qr2', url: 'https://www.google.com/maps?q=12.7752578,77.4843467&z=17&hl=en' }
  ];

  targets.forEach(({ id, url }) => {
    const el = document.getElementById(id);
    if (!el || !window.QRCode) return;
    try {
      new QRCode(el, {
        text: url,
        width: 128,
        height: 128,
        colorDark: "#000000",
        colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.H
      });
    } catch (e) {
      console.error('QR generation failed for', url, e);
      // Fallback: show plain link so users can still click
      el.outerHTML = '<a class="text-white-50" target="_blank" rel="noopener" href="' + url + '">Open map</a>';
    }
  });

});
</script>

<!-- Main JS File -->
<script src="assets/js/main.js"></script>

<div aria-live="polite" aria-atomic="true" class="position-fixed start-50 translate-middle-x pb-4" style="z-index:1080;bottom:0;">
  <div id="toastSuccess" class="toast align-items-center text-bg-success border-0" role="alert" data-bs-delay="5000">
    <div class="d-flex">
      <div class="toast-body" id="toastSuccessBody">Thank you! Your message has been sent.</div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
  <div id="toastError" class="toast align-items-center text-bg-danger border-0 mt-2" role="alert" data-bs-delay="7000">
    <div class="d-flex">
      <div class="toast-body" id="toastErrorBody">Message could not be sent.</div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
    </div>
  </div>
</div>

<style>
  /* Keep the template loader visible; hide only the banners */
  .php-email-form .sent-message,
  .php-email-form .error-message { display: none !important; }

  .qr-card .qr-box {
    background: #fff;
    border-radius: .5rem;
    padding: .5rem;
    display: inline-block;
    line-height: 0; /* remove extra gap around the img */
  }
  .qr-img img { display:block; width:128px; height:128px; }

</style>
  </body>
</html>
