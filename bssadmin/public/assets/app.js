// /public/assets/app.js
document.addEventListener("DOMContentLoaded", () => {
  const btn = document.getElementById("hamburger");
  const body = document.body;
  const KEY = "ui.sidebar.collapsed";

  function apply(collapsed) {
    if (collapsed) body.classList.add("sidebar-collapsed");
    else body.classList.remove("sidebar-collapsed");
    if (btn) btn.setAttribute("aria-expanded", String(!collapsed));
  }

  // Apply saved state
  const saved = localStorage.getItem(KEY);
  apply(saved === "1");

  // Click handler
  btn?.addEventListener("click", () => {
    const collapsed = !body.classList.contains("sidebar-collapsed");
    apply(collapsed);
    localStorage.setItem(KEY, collapsed ? "1" : "0");
  });

  // Expose (optional) helper if you ever need to control it elsewhere
  window.setSidebarCollapsed = (v) => {
    apply(Boolean(v));
    localStorage.setItem(KEY, v ? "1" : "0");
  };
});

const mq = window.matchMedia("(max-width: 991.98px)");
mq.addEventListener?.("change", () => {
  // If user hasn't explicitly chosen a state, collapse on small screens
  const hasChoice = localStorage.getItem("ui.sidebar.collapsed") !== null;
  if (!hasChoice) window.setSidebarCollapsed(mq.matches);
});
// Run once on load
if (localStorage.getItem("ui.sidebar.collapsed") === null) {
  window.setSidebarCollapsed(mq.matches);
}

document.addEventListener("DOMContentLoaded", () => {
  const tooltipTriggerList = [].slice.call(
    document.querySelectorAll('[data-bs-toggle="tooltip"]')
  );
  const tooltips = tooltipTriggerList.map((el) => new bootstrap.Tooltip(el));

  function toggleTooltips() {
    const collapsed = document.body.classList.contains("sidebar-collapsed");
    tooltips.forEach((t) => (collapsed ? t.enable() : t.disable()));
  }

  toggleTooltips();
  window.addEventListener("resize", toggleTooltips);
  document.getElementById("hamburger")?.addEventListener(
    "click",
    () => setTimeout(toggleTooltips, 210) // wait for animation
  );
});

// Password visibility toggle (delegated)
document.addEventListener("click", (e) => {
  const btn = e.target.closest('[data-toggle="password"]');
  if (!btn) return;

  // Prefer the immediate previous sibling (typical input-group layout)
  let input = btn.previousElementSibling;
  // Fallback: look for the input inside the nearest .password-toggle wrapper
  if (!input || !(input instanceof HTMLInputElement)) {
    const wrap = btn.closest(".password-toggle");
    input = wrap ? wrap.querySelector("input.form-control") : null;
  }
  if (!input) return;

  // Toggle type
  const showing = input.type === "text";
  input.type = showing ? "password" : "text";

  // Update icon + ARIA
  const icon = btn.querySelector("i");
  if (icon) icon.className = showing ? "bi bi-eye" : "bi bi-eye-slash";
  btn.setAttribute("aria-pressed", String(!showing));
  btn.setAttribute("aria-label", showing ? "Show password" : "Hide password");
});
