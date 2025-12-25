(function () {
  "use strict";

  // ---------- Shared refs ----------
  const body = document.body;
  const header = document.querySelector("#header");

  // ---------- Helpers ----------
  const hasStickyHeader = () =>
    !!header &&
    (header.classList.contains("scroll-up-sticky") ||
      header.classList.contains("sticky-top") ||
      header.classList.contains("fixed-top"));

  // ---------- Body .scrolled toggle (single source of truth) ----------
  function updateBodyScrolled() {
    if (!hasStickyHeader()) return;
    if (window.scrollY > 100) body.classList.add("scrolled");
    else body.classList.remove("scrolled");
  }
  window.addEventListener("load", updateBodyScrolled);
  document.addEventListener("scroll", updateBodyScrolled);

  // ---------- Scroll-up-sticky header behavior ----------
  if (header && header.classList.contains("scroll-up-sticky")) {
    let lastScrollTop = 0;
    window.addEventListener("scroll", () => {
      const scrollTop =
        window.pageYOffset || document.documentElement.scrollTop;

      if (scrollTop > lastScrollTop && scrollTop > header.offsetHeight) {
        // scrolling down past header height -> hide header
        header.style.setProperty("position", "sticky", "important");
        header.style.top = `-${header.offsetHeight + 50}px`;
      } else if (scrollTop > header.offsetHeight) {
        // scrolling up but still past header height -> show header
        header.style.setProperty("position", "sticky", "important");
        header.style.top = "0";
      } else {
        // near top -> reset inline styles
        header.style.removeProperty("top");
        header.style.removeProperty("position");
      }

      lastScrollTop = scrollTop <= 0 ? 0 : scrollTop;
    });
  }

  // ---------- Mobile nav toggle ----------
  const mobileNavToggleBtn = document.querySelector(".mobile-nav-toggle");
  const mobileNavIcon = mobileNavToggleBtn
    ? mobileNavToggleBtn.querySelector("i")
    : null;

  function mobileNavToggle() {
    const isActive = body.classList.toggle("mobile-nav-active");
    if (mobileNavIcon) {
      mobileNavIcon.classList.toggle("bi-list", !isActive);
      mobileNavIcon.classList.toggle("bi-x", isActive);
    }
    if (mobileNavToggleBtn) {
      mobileNavToggleBtn.setAttribute("aria-expanded", String(isActive));
    }
  }
  if (mobileNavToggleBtn) {
    mobileNavToggleBtn.addEventListener("click", mobileNavToggle);
  }

  // Hide mobile nav on same-page/hash links
  document.querySelectorAll("#navmenu a").forEach((a) => {
    a.addEventListener("click", () => {
      if (body.classList.contains("mobile-nav-active")) {
        mobileNavToggle();
      }
    });
  });

  // Toggle mobile nav dropdowns
  document.querySelectorAll(".navmenu .toggle-dropdown").forEach((btn) => {
    btn.addEventListener("click", function (e) {
      e.preventDefault();
      const li = this.parentNode;
      li.classList.toggle("active");
      const dropdown = li.nextElementSibling;
      if (dropdown) dropdown.classList.toggle("dropdown-active");
      e.stopImmediatePropagation();
    });
  });

  // ---------- Preloader ----------
  const preloader = document.querySelector("#preloader");
  if (preloader) {
    window.addEventListener("load", () => preloader.remove());
  }

  // ---------- Scroll-top button ----------
  const scrollTopBtn = document.querySelector(".scroll-top");
  function toggleScrollTopBtn() {
    if (!scrollTopBtn) return;
    if (window.scrollY > 100) scrollTopBtn.classList.add("active");
    else scrollTopBtn.classList.remove("active");
  }
  if (scrollTopBtn) {
    scrollTopBtn.addEventListener("click", (e) => {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: "smooth" });
    });
    window.addEventListener("load", toggleScrollTopBtn);
    document.addEventListener("scroll", toggleScrollTopBtn);
  }

  // ---------- AOS (guarded) ----------
  function aosInit() {
    if (window.AOS && typeof AOS.init === "function") {
      AOS.init({
        duration: 600,
        easing: "ease-in-out",
        once: true,
        mirror: false,
      });
    }
  }
  window.addEventListener("load", aosInit);

  // ---------- Bootstrap Carousel indicators (buttons) ----------
  document.querySelectorAll(".carousel").forEach((carousel, i) => {
    // Ensure an id (required by data-bs-target)
    if (!carousel.id) carousel.id = `carousel-${i + 1}`;

    const indicators = carousel.querySelector(".carousel-indicators");
    const items = carousel.querySelectorAll(".carousel-item");
    if (!indicators || items.length === 0) return;

    indicators.innerHTML = "";
    items.forEach((_, idx) => {
      const btn = document.createElement("button");
      btn.type = "button";
      btn.setAttribute("data-bs-target", `#${carousel.id}`);
      btn.setAttribute("data-bs-slide-to", String(idx));
      btn.setAttribute("aria-label", `Slide ${idx + 1}`);
      if (idx === 0) {
        btn.classList.add("active");
        btn.setAttribute("aria-current", "true");
      }
      indicators.appendChild(btn);
    });
  });

  // ---------- Swiper (guarded) ----------
  function initSwiper() {
    if (!window.Swiper) return;
    document.querySelectorAll(".init-swiper").forEach((el) => {
      const cfgEl = el.querySelector(".swiper-config");
      if (!cfgEl) return;

      let config = {};
      try {
        config = JSON.parse((cfgEl.textContent || "").trim() || "{}");
      } catch (err) {
        console.error("Invalid swiper-config JSON", err);
      }

      if (
        el.classList.contains("swiper-tab") &&
        typeof window.initSwiperWithCustomPagination === "function"
      ) {
        window.initSwiperWithCustomPagination(el, config);
      } else {
        new Swiper(el, config);
      }
    });
  }
  window.addEventListener("load", initSwiper);

  // ---------- GLightbox (guarded) ----------
  if (window.GLightbox) {
    GLightbox({ selector: ".glightbox" });
  }
})();
