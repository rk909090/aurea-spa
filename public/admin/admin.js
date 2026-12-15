// Ask before destructive admin actions (forms with data-confirm).
document.addEventListener("submit", function (e) {
  var msg = e.target.getAttribute && e.target.getAttribute("data-confirm");
  if (msg && !window.confirm(msg)) e.preventDefault();
});

// Off-canvas sidebar on small screens.
(function () {
  var body = document.body, btn = document.querySelector(".menu-btn"),
      close = document.querySelector(".close-btn"), scrim = document.querySelector(".scrim");
  if (!btn) return;
  function set(open) {
    body.classList.toggle("nav-open", open);
    btn.setAttribute("aria-expanded", open ? "true" : "false");
    if (scrim) scrim.hidden = !open;
    if (open) { var a = document.querySelector(".side-nav a"); if (a) a.focus(); } else { btn.focus(); }
  }
  btn.addEventListener("click", function () { set(true); });
  if (close) close.addEventListener("click", function () { set(false); });
  if (scrim) scrim.addEventListener("click", function () { set(false); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape" && body.classList.contains("nav-open")) set(false); });
})();
