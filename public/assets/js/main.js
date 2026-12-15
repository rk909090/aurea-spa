/* AUREA Home Spa — landing page script
 * Harga & paket dibaca dari <script id="aurea-data"> yang dibuat tools/build.py
 * dari data/aurea.json. Kartu paket sudah dirender statis di HTML (untuk SEO);
 * skrip ini hanya menambahkan interaksi, form reservasi, dan pencatatan lead.
 */
(function () {
  "use strict";

  var dataEl = document.getElementById("aurea-data");
  if (!dataEl) return;
  var D = JSON.parse(dataEl.textContent);
  var WA_NUMBER = D.whatsapp;
  var LOADED_AT = Date.now();

  var PROMO = { id: D.promo.id, name: D.promo.name, options: [{ dur: D.promo.durNote, price: D.promo.price }] };
  var CONSULT = { id: "konsultasi", name: "Belum tahu — mau konsultasi dulu", options: [{ dur: "Menyesuaikan saran admin", price: null }] };
  var ALL = [PROMO].concat(D.signature, D.family, [CONSULT]);
  function findPkg(id) { for (var i = 0; i < ALL.length; i++) if (ALL[i].id === id) return ALL[i]; return null; }

  /* ---------------- helpers ---------------- */
  function rupiah(n) { return n.toLocaleString("id-ID"); }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
  function waLink(text) { return "https://wa.me/" + WA_NUMBER + "?text=" + encodeURIComponent(text); }
  function pkgLabel(p) { return p.items ? p.name + " (" + p.items.join(" + ") + ")" : p.name; }
  function pkgMessage(p, o) {
    var line = o.what ? o.what + " (" + (o.sub ? o.sub.toLowerCase() : o.dur) + ")" : "durasi " + o.dur;
    return "Halo AUREA Home Spa 👋\nSaya tertarik " + pkgLabel(p) + ", " + line + " — Rp" + rupiah(o.price) + ".\nBoleh info jadwal terapis yang tersedia? 🙏";
  }

  var MSG = {
    tanya: "Halo AUREA Home Spa 👋\nSaya mau tanya-tanya soal pijat di rumah. Apakah area saya bisa dilayani?",
    promo: "Halo AUREA Home Spa 👋\nSaya tertarik promo Full Body Massage Rp100.000. Boleh info durasi dan jadwal terapis yang tersedia?"
  };
  document.querySelectorAll("[data-wa]").forEach(function (a) {
    var key = a.getAttribute("data-wa");
    if (MSG[key]) a.href = waLink(MSG[key]);
  });

  /* ---------------- attribution (first touch, per session) ---------------- */
  var ATTR_KEY = "aurea_attr";
  function getAttr() {
    try { return JSON.parse(sessionStorage.getItem(ATTR_KEY)) || {}; } catch (e) { return {}; }
  }
  // Keeps the first landing of the session, but a new visit that carries
  // campaign parameters (utm_*, gclid, fbclid) always replaces it.
  (function saveAttr() {
    var keys = ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term", "gclid", "fbclid"];
    var q = new URLSearchParams(location.search);
    var hasCampaign = keys.some(function (k) { return q.get(k); });
    if (getAttr().landing && !hasCampaign) return;
    var a = { landing: (location.pathname + location.search).slice(0, 250), referrer: (document.referrer || "").slice(0, 250) };
    keys.forEach(function (k) { if (q.get(k)) a[k] = q.get(k).slice(0, 120); });
    try { sessionStorage.setItem(ATTR_KEY, JSON.stringify(a)); } catch (e) { /* ignore */ }
  })();

  /* ---------------- analytics events for the Google tag / GA4 (no personal data) ----------------
     GTM-KQ7B4RQN is a Google tag: it sends gtag('event', ...) commands to GA4 (G-CHB9DXEH06).
     Plain dataLayer.push({event: ...}) objects are NOT forwarded by a Google tag. */
  function dl(eventName, params) {
    try {
      if (typeof window.gtag === "function") {
        window.gtag("event", eventName, params || {});
      } else {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push(["event", eventName, params || {}]);
      }
    } catch (e) { /* analytics must never break the page */ }
  }

  /* ---------------- click tracking (no personal data) ---------------- */
  function track(source, pkg, dur) {
    var body = JSON.stringify({ source: source || "", package: pkg || "", duration: dur || "", attr: getAttr() });
    try {
      if (navigator.sendBeacon) {
        navigator.sendBeacon("/api/click.php", new Blob([body], { type: "application/json" }));
      } else {
        fetch("/api/click.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: body, keepalive: true });
      }
    } catch (e) { /* tracking must never break the page */ }
  }
  document.addEventListener("click", function (e) {
    var a = e.target.closest("a[data-track]");
    if (!a) return;
    var src = a.getAttribute("data-track");
    var pkg = "", dur = "";
    var card = a.closest(".pkg");
    if (card) {
      pkg = card.getAttribute("data-id");
      var on = card.querySelector('.dur button[aria-pressed="true"]');
      dur = on ? on.getAttribute("data-dur") : "";
    } else if (src.indexOf("paket-") === 0) {
      pkg = src.slice(6);
    } else if (src === "promo") {
      pkg = PROMO.id;
    }
    track(src, pkg, dur);
    var pk = findPkg(pkg);
    dl("click_whatsapp", { link_location: src, package_id: pkg || "(none)", package_name: pk ? pk.name : "(none)", package_option: dur || "(none)" });
  });

  /* ---------------- signature cards: duration switch ---------------- */
  var grid = document.getElementById("pkg-grid");
  if (grid) {
    grid.addEventListener("click", function (e) {
      var b = e.target.closest(".dur button");
      if (!b) return;
      var card = b.closest(".pkg");
      var p = findPkg(card.getAttribute("data-id"));
      var k = +b.getAttribute("data-k");
      var o = p.options[k];
      card.querySelectorAll(".dur button").forEach(function (x) { x.setAttribute("aria-pressed", String(x === b)); });
      card.querySelector(".amt").textContent = rupiah(o.price);
      card.querySelector(".per").textContent = "/ " + o.dur;
      card.querySelector(".pkg-wa").href = waLink(pkgMessage(p, o));
      card.querySelector("[data-pick]").setAttribute("data-k", String(k));
    });
  }

  /* ---------------- reservation form ---------------- */
  var form = document.getElementById("book-form");
  var selPkg = document.getElementById("f-paket");
  var selDur = document.getElementById("f-durasi");
  var sumPrice = document.getElementById("sum-price");
  var sumNote = document.getElementById("sum-note");
  var errBox = document.getElementById("form-error");

  function optionText(o) {
    var label = o.what ? o.what + (o.sub ? " (" + o.sub.toLowerCase() + ")" : "") : o.dur;
    return o.price == null ? label : label + " — Rp" + rupiah(o.price);
  }

  function buildPkgSelect() {
    var groups = [["Promo", [PROMO]], ["Signature AUREA Treatments", D.signature], ["Paket Ibu & Anak", D.family], ["Lainnya", [CONSULT]]];
    selPkg.innerHTML = '<option value="">Pilih paket…</option>' + groups.map(function (g) {
      return '<optgroup label="' + esc(g[0]) + '">' + g[1].map(function (p) {
        var prices = p.options.map(function (o) { return o.price; }).filter(function (x) { return x != null; });
        var from = prices.length ? " · mulai Rp" + rupiah(Math.min.apply(null, prices)) : "";
        return '<option value="' + p.id + '">' + esc(p.name) + from + "</option>";
      }).join("") + "</optgroup>";
    }).join("");
    buildDurSelect(0);
  }

  function buildDurSelect(k) {
    var p = findPkg(selPkg.value);
    if (!p) {
      selDur.innerHTML = '<option value="">Pilih paket dulu</option>';
      selDur.disabled = true;
    } else {
      selDur.disabled = false;
      selDur.innerHTML = p.options.map(function (o, i) { return '<option value="' + i + '">' + esc(optionText(o)) + "</option>"; }).join("");
      selDur.value = String(k || 0);
    }
    updateSummary();
  }

  function updateSummary() {
    var p = findPkg(selPkg.value);
    if (!p) { sumPrice.textContent = "—"; sumNote.textContent = "Pilih paket & durasi dulu ya, kak."; return; }
    var o = p.options[+selDur.value || 0];
    if (o.price == null) {
      sumPrice.textContent = "Konsultasi";
      sumNote.textContent = "Admin akan bantu pilihkan paket & menginfokan totalnya.";
    } else {
      sumPrice.textContent = "Rp" + rupiah(o.price);
      sumNote.textContent = (p.id === PROMO.id ? "Durasi promo dikonfirmasi admin. " : "") + "Belum termasuk biaya transport — dicantumkan admin di konfirmasi reservasi.";
    }
  }

  // Accepts 08…, 62…, +62… ; returns 62xxxxxxxxx or "" when invalid
  function normalizePhone(v) {
    var d = String(v || "").replace(/[^\d+]/g, "");
    if (d.indexOf("+") === 0) d = d.slice(1);
    if (d.indexOf("0") === 0) d = "62" + d.slice(1);
    else if (d.indexOf("8") === 0) d = "62" + d;
    return /^62\d{8,13}$/.test(d) ? d : "";
  }

  function sendLead(payload) {
    var body = JSON.stringify(payload);
    try {
      fetch("/api/lead.php", { method: "POST", headers: { "Content-Type": "application/json" }, body: body, keepalive: true, credentials: "same-origin" })
        .catch(function () { /* the WhatsApp message is the fallback */ });
    } catch (e) {
      try { navigator.sendBeacon("/api/lead.php", new Blob([body], { type: "application/json" })); } catch (e2) { /* ignore */ }
    }
  }

  if (form) {
    buildPkgSelect();
    var pickedFrom = "form";
    function pickedEvent() {
      var p = findPkg(selPkg.value);
      if (!p) return;
      var o = p.options[+selDur.value || 0] || {};
      dl("select_package", { package_id: p.id, package_name: p.name, package_option: o.dur || "(none)", select_method: pickedFrom });
      pickedFrom = "form";
    }
    selPkg.addEventListener("change", function () { buildDurSelect(0); pickedEvent(); });
    selDur.addEventListener("change", updateSummary);

    var now = new Date();
    var pad = function (n) { return (n < 10 ? "0" : "") + n; };
    document.getElementById("f-tanggal").min = now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate());

    document.addEventListener("click", function (e) {
      var a = e.target.closest("[data-pick]");
      if (!a) return;
      var id = a.getAttribute("data-pick");
      if (!findPkg(id)) return;
      selPkg.value = id;
      buildDurSelect(+a.getAttribute("data-k") || 0);
      pickedFrom = "card";
      pickedEvent();
    });

    form.addEventListener("input", function (e) { if (e.target.classList) e.target.classList.remove("invalid"); });

    // Nomor WhatsApp: hanya angka (tempel "+62 812-…" jadi "62812…"), posisi kursor dijaga.
    var waInput = form.elements.whatsapp;
    if (waInput) {
      waInput.addEventListener("input", function () {
        var v = waInput.value;
        if (!/\D/.test(v) && v.length <= 15) return;
        var pos = waInput.selectionStart || v.length;
        var before = v.slice(0, pos).replace(/\D/g, "").length;
        waInput.value = v.replace(/\D/g, "").slice(0, 15);
        try { waInput.setSelectionRange(before, before); } catch (err) {}
      });
    }

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var f = form.elements;
      var missing = [];
      [["paket", "paket"], ["tanggal", "tanggal"], ["jam", "jam"], ["nama", "nama"], ["alamat", "alamat"]].forEach(function (pair) {
        var el = f[pair[0]];
        if (!el.value || !String(el.value).trim()) { missing.push(pair[1]); el.classList.add("invalid"); }
      });
      var phone = normalizePhone(f.whatsapp.value);
      if (!phone) { missing.push("nomor WhatsApp yang valid"); f.whatsapp.classList.add("invalid"); }
      var gender = form.querySelector('input[name="gender"]:checked');
      if (!gender) missing.push("gender pelanggan");
      if (f.tanggal.value && f.tanggal.value < f.tanggal.min) { missing.push("tanggal (tidak boleh lewat)"); f.tanggal.classList.add("invalid"); }

      if (missing.length) {
        errBox.hidden = false;
        errBox.textContent = "Mohon lengkapi: " + missing.join(", ") + ".";
        return;
      }
      errBox.hidden = true;

      var p = findPkg(f.paket.value);
      var o = p.options[+f.durasi.value || 0];
      var d = f.tanggal.value.split("-");
      var tgl = new Date(+d[0], +d[1] - 1, +d[2]).toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
      var tekanan = (form.querySelector('input[name="tekanan"]:checked') || {}).value || "Menyesuaikan";
      var pilihan = o.what ? o.what + (o.sub ? " (" + o.sub.toLowerCase() + ")" : "") : o.dur;

      sendLead({
        nama: f.nama.value.trim(),
        whatsapp: phone,
        alamat: f.alamat.value.trim(),
        gender: gender.value,
        package_id: p.id,
        option_index: +f.durasi.value || 0,
        tanggal: f.tanggal.value,
        jam: f.jam.value,
        tekanan: tekanan,
        catatan: f.catatan.value.trim(),
        website: f.website.value, // honeypot: must stay empty
        elapsed_ms: Date.now() - LOADED_AT,
        attr: getAttr()
      });

      var lines = [
        "Halo AUREA Home Spa 👋",
        "Saya mau reservasi pijat di rumah:",
        "",
        "*Detail Customer*",
        "- Nama: " + f.nama.value.trim(),
        "- No. WhatsApp: " + phone,
        "- Alamat: " + f.alamat.value.trim().replace(/\s*\n\s*/g, ", "),
        "- Gender: " + gender.value,
        "",
        "*Detail Layanan*",
        "- Paket: " + pkgLabel(p),
        "- " + (o.what ? "Pilihan: " : "Durasi: ") + pilihan,
        "- Tekanan: " + tekanan
      ];
      if (o.price != null) lines.push("- Harga paket: Rp" + rupiah(o.price));
      lines.push("", "*Jadwal Reservasi*", "- Tanggal: " + tgl, "- Waktu: " + f.jam.value.replace(":", "."));
      if (f.catatan.value.trim()) lines.push("", "*Catatan*", f.catatan.value.trim());
      lines.push("", "Mohon info ketersediaan terapis & total biaya (termasuk transport) ya kak 🙏");

      dl("generate_lead", {
        currency: "IDR",
        value: o.price != null ? o.price : 0,
        package_id: p.id,
        package_name: p.name,
        package_option: o.dur || "(none)",
        lead_source: "form_whatsapp"
      });

      var url = waLink(lines.join("\n"));
      var win = window.open(url, "_blank", "noopener");
      if (!win) window.location.href = url;
    });
  }

  /* ---------------- FAQ: which questions people open ---------------- */
  document.querySelectorAll(".faq details").forEach(function (det) {
    det.addEventListener("toggle", function () {
      if (!det.open) return;
      var q = det.querySelector("summary");
      dl("faq_open", { faq_question: q ? q.textContent.trim().slice(0, 100) : "" });
    });
  });

  /* ---------------- UI: header, mobile bar, reveal ---------------- */
  var header = document.querySelector(".site-header");
  var bar = document.querySelector(".mobile-bar");
  function onScroll() {
    var y = window.scrollY || window.pageYOffset;
    if (header) header.classList.toggle("scrolled", y > 30);
    if (bar) bar.classList.toggle("show", y > window.innerHeight * 0.6);
  }
  window.addEventListener("scroll", onScroll, { passive: true });
  onScroll();

  var yearEl = document.getElementById("year");
  if (yearEl) yearEl.textContent = String(new Date().getFullYear());

  var items = document.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add("in"); io.unobserve(en.target); }
      });
    }, { rootMargin: "0px 0px -8% 0px", threshold: 0.08 });
    items.forEach(function (el, i) {
      if (el.closest(".pkg-grid, .fam-grid, .why-grid, .steps, .faq-list")) el.style.transitionDelay = (i % 4) * 80 + "ms";
      io.observe(el);
    });
  } else {
    items.forEach(function (el) { el.classList.add("in"); });
  }
})();
