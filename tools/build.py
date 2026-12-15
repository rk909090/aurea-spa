"""Render data/aurea.json into the static site (public/).

Fills the <!--BUILD:name-->...<!--/BUILD:name--> blocks in public/index.html
(package cards, family cards, price table, FAQ, JSON-LD, embedded data, asset
versions) and regenerates public/llms.txt and public/sitemap.xml.
Static HTML matters: search engines and AI answer engines read prices and
FAQ without running JavaScript.

Usage: python tools/build.py [--date YYYY-MM-DD]
"""
import argparse
import datetime as dt
import hashlib
import html
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PUB = ROOT / "public"
DATA = json.loads((ROOT / "data" / "aurea.json").read_text(encoding="utf-8"))
BIZ = DATA["business"]
SITE = BIZ["url"].rstrip("/")
WA = BIZ["whatsapp"]

BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus",
         "September", "Oktober", "November", "Desember"]


def e(s):
    return html.escape(str(s), quote=True)


def rp(n):
    return f"{n:,}".replace(",", ".")


def tanggal_id(d):
    return f"{d.day} {BULAN[d.month - 1]} {d.year}"


def wa_link(text):
    from urllib.parse import quote
    return f"https://wa.me/{WA}?text={quote(text)}"


def label(p):
    return f"{p['name']} ({' + '.join(p['items'])})" if p.get("items") else p["name"]


def pkg_msg(p, o):
    line = (f"{o['what']} ({o['sub'].lower() if o.get('sub') else o['dur']})" if o.get("what")
            else f"durasi {o['dur']}")
    return (f"Halo AUREA Home Spa 👋\nSaya tertarik {label(p)}, {line} — Rp{rp(o['price'])}."
            "\nBoleh info jadwal terapis yang tersedia? 🙏")


WA_ICON = '<svg class="ico" aria-hidden="true"><use href="#i-wa"/></svg>'


def render_signature():
    out = []
    for i, p in enumerate(DATA["signature"], 1):
        o0 = p["options"][0]
        badge = f'<span class="pkg-badge">{e(p["badge"])}</span>' if p.get("badge") else ""
        buttons = "".join(
            f'<button type="button" data-k="{k}" data-price="{o["price"]}" data-dur="{e(o["dur"])}" '
            f'aria-pressed="{"true" if k == 0 else "false"}">{e(o["dur"])}</button>'
            for k, o in enumerate(p["options"]))
        items = "".join(f"<li>{e(it)}</li>" for it in p["items"])
        price_list = " · ".join(f'{o["dur"]} Rp{rp(o["price"])}' for o in p["options"])
        out.append(f'''
      <article class="pkg reveal" id="paket-{p["id"]}" data-id="{p["id"]}">
        <div class="pkg-media">
          <span class="pkg-no">No. 0{i}</span>{badge}
          <img src="/assets/img/{p["img"]}-800.webp" srcset="/assets/img/{p["img"]}-600.webp 600w, /assets/img/{p["img"]}-800.webp 800w" sizes="(max-width: 640px) 92vw, (max-width: 1080px) 46vw, 370px" width="800" height="1000" loading="lazy" decoding="async" alt="Ilustrasi {e(p["name"])}: {e(", ".join(p["items"]))}">
        </div>
        <div class="pkg-body">
          <h3 class="pkg-name">{e(p["name"])}</h3>
          <ul class="pkg-items" aria-label="Isi {e(p["name"])}">{items}</ul>
          <p class="sr-only">Harga {e(p["name"])}: {e(price_list)}.</p>
          <div class="dur" role="group" aria-label="Pilih durasi {e(p["name"])}">{buttons}</div>
          <p class="pkg-price" aria-live="polite"><span class="rp">Rp</span><span class="amt">{rp(o0["price"])}</span><span class="per">/ {e(o0["dur"])}</span></p>
          <div class="pkg-actions">
            <a class="btn btn-gold pkg-wa" data-track="paket-{p["id"]}" target="_blank" rel="noopener" href="{e(wa_link(pkg_msg(p, o0)))}">{WA_ICON} Pesan via WhatsApp</a>
            <a class="link-arrow" href="#reservasi" data-pick="{p["id"]}" data-k="0">atau isi form reservasi &rarr;</a>
          </div>
        </div>
      </article>''')
    return "".join(out) + "\n      "


def render_family():
    out = []
    for p in DATA["family"]:
        msg = (f"Halo AUREA Home Spa 👋\nSaya tertarik {p['name']} ("
               + " / ".join(f"{o['what']} Rp{rp(o['price'])}" for o in p["options"])
               + ").\nBoleh info jadwal terapis yang tersedia? 🙏")
        free = '<span class="fam-free">FREE Totok Wajah</span>' if p.get("free") else ""
        opts = "".join(
            f'<li><div class="o-top"><span class="o-what">{e(o["what"])}</span>'
            f'<span class="o-price"><span class="sr-only">Rp{rp(o["price"])}</span><span aria-hidden="true">{o["price"] // 1000}k</span></span></div>'
            + (f'<p class="o-sub">{e(o["sub"])}</p>' if o.get("sub") else "") + "</li>"
            for o in p["options"])
        out.append(f'''
      <article class="fam reveal" id="paket-{p["id"]}">
        <div class="fam-media">{free}
          <img src="/assets/img/{p["img"]}-600.webp" width="600" height="750" loading="lazy" decoding="async" alt="Ilustrasi {e(p["name"])}">
        </div>
        <div class="fam-body">
          <h3 class="fam-name">{e(p["name"])}</h3>
          <p class="fam-for">{e(p["forWho"])}</p>
          <ul class="fam-opts">{opts}</ul>
          <a class="btn btn-gold btn-sm" data-track="paket-{p["id"]}" target="_blank" rel="noopener" href="{e(wa_link(msg))}">{WA_ICON} Tanya &amp; Pesan</a>
          <a class="link-arrow fam-form" href="#reservasi" data-pick="{p["id"]}" data-k="0">isi form reservasi &rarr;</a>
        </div>
      </article>''')
    return "".join(out) + "\n      "


def price_rows():
    """(group, package, content, duration, price) for every priced option."""
    rows = []
    pr = DATA["promo"]
    rows.append(("Promo", pr["name"], "Full Body Massage", pr["durNote"], pr["price"]))
    for p in DATA["signature"]:
        for o in p["options"]:
            rows.append(("Signature", p["name"], " + ".join(p["items"]), o["dur"], o["price"]))
    for p in DATA["family"]:
        for o in p["options"]:
            rows.append(("Ibu & Anak", p["name"], o["what"], o.get("sub", o["dur"]).replace("Durasi total ", ""), o["price"]))
    return rows


def render_pricetable(updated):
    body = []
    for g, name, what, dur, price in price_rows():
        body.append(f'<tr><th scope="row">{e(name)}<span class="t-group">{e(g)}</span></th>'
                    f'<td>{e(what)}</td><td>{e(dur)}</td><td class="t-price">Rp{rp(price)}</td></tr>')
    return f'''
      <table class="price-table">
        <caption>Daftar harga AUREA Home Spa. Harga belum termasuk biaya transport terapis. Diperbarui {e(tanggal_id(updated))}.</caption>
        <thead><tr><th scope="col">Paket</th><th scope="col">Isi</th><th scope="col">Durasi</th><th scope="col">Harga</th></tr></thead>
        <tbody>
          {"".join(body)}
        </tbody>
      </table>
      '''


def render_faq():
    out = []
    for i, f in enumerate(DATA["faq"]):
        out.append(f'''
      <details class="reveal"{" open" if i < 2 else ""}>
        <summary><h3>{e(f["q"])}</h3></summary>
        <p>{e(f["a"])}</p>
      </details>''')
    return "".join(out) + "\n      "


def jsonld(updated):
    offers = []
    pr = DATA["promo"]
    offers.append({"@type": "Offer", "name": pr["name"], "price": str(pr["price"]), "priceCurrency": "IDR",
                   "itemOffered": {"@type": "Service", "name": "Full Body Massage",
                                   "description": "Pijat seluruh tubuh (Full Body Massage) panggilan ke rumah. Durasi dikonfirmasi admin."}})
    for p in DATA["signature"]:
        for o in p["options"]:
            offers.append({"@type": "Offer", "name": f'{p["name"]} — {o["dur"]}', "price": str(o["price"]),
                           "priceCurrency": "IDR", "url": f"{SITE}/#paket-{p['id']}",
                           "itemOffered": {"@type": "Service", "name": p["name"],
                                           "description": f'{" + ".join(p["items"])}, durasi {o["dur"]}. Terapis datang ke rumah.'}})
    for p in DATA["family"]:
        for o in p["options"]:
            offers.append({"@type": "Offer", "name": f'{p["name"]} — {o["what"]}', "price": str(o["price"]),
                           "priceCurrency": "IDR", "url": f"{SITE}/#paket-{p['id']}",
                           "itemOffered": {"@type": "Service", "name": p["name"],
                                           "description": f'{o["what"]}' + (f' ({o["sub"].lower()})' if o.get("sub") else "")
                                           + f'. {p["forWho"]}. Terapis datang ke rumah.'}})
    graph = {
        "@context": "https://schema.org",
        "@graph": [
            {"@type": "WebSite", "@id": f"{SITE}/#website", "url": f"{SITE}/", "name": BIZ["name"],
             "inLanguage": "id-ID", "publisher": {"@id": f"{SITE}/#business"}},
            {"@type": "HealthAndBeautyBusiness", "@id": f"{SITE}/#business", "name": BIZ["name"],
             "alternateName": BIZ["alternateName"], "description": BIZ["description"], "slogan": BIZ["slogan"],
             "url": f"{SITE}/",
             "logo": {"@type": "ImageObject", "url": f"{SITE}/assets/img/emblem-512.png", "width": 512, "height": 512},
             "image": [f"{SITE}/assets/img/og-aurea.jpg", f"{SITE}/assets/img/hero-1600.webp"],
             "telephone": BIZ["phoneIntl"], "priceRange": "Rp50.000–Rp200.000", "currenciesAccepted": "IDR",
             "knowsLanguage": "id",
             "contactPoint": {"@type": "ContactPoint", "contactType": "reservations", "telephone": BIZ["phoneIntl"],
                              "url": f"https://wa.me/{WA}", "availableLanguage": ["id"]},
             "makesOffer": offers},
            {"@type": "WebPage", "@id": f"{SITE}/#webpage", "url": f"{SITE}/",
             "name": "AUREA Home Spa — Pijat & Spa Panggilan ke Rumah", "inLanguage": "id-ID",
             "isPartOf": {"@id": f"{SITE}/#website"}, "about": {"@id": f"{SITE}/#business"},
             "primaryImageOfPage": f"{SITE}/assets/img/og-aurea.jpg", "dateModified": updated.isoformat(),
             "description": BIZ["description"]},
            {"@type": "FAQPage", "@id": f"{SITE}/#faq", "isPartOf": {"@id": f"{SITE}/#webpage"},
             "mainEntity": [{"@type": "Question", "name": f["q"],
                             "acceptedAnswer": {"@type": "Answer", "text": f["a"]}} for f in DATA["faq"]]},
        ],
    }
    txt = json.dumps(graph, ensure_ascii=False, indent=1).replace("</", "<\\/")
    return f'\n  <script type="application/ld+json">\n{txt}\n  </script>\n  '


def render_data():
    payload = {k: DATA[k] for k in ("promo", "signature", "family")}
    payload["whatsapp"] = WA
    txt = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/")
    return f'\n<script type="application/json" id="aurea-data">{txt}</script>\n'


def ver(path):
    return hashlib.sha1(path.read_bytes()).hexdigest()[:10]


def llms_txt(updated):
    lines = [
        f"# {BIZ['name']}", "",
        f"> {BIZ['description']}", "",
        f"- Website: {SITE}/",
        f"- WhatsApp reservasi: {BIZ['phoneDisplay']} (https://wa.me/{WA})",
        f"- Slogan: {BIZ['slogan']}",
        "- Jenis layanan: pijat & spa panggilan (homecare) — terapis datang ke rumah pelanggan.",
        "- Semua harga dalam Rupiah dan BELUM termasuk biaya transport terapis (dicantumkan di konfirmasi reservasi).",
        f"- Data diperbarui: {updated.isoformat()}", "",
        "## Daftar harga", "",
        "| Kategori | Paket | Isi | Durasi | Harga |",
        "|---|---|---|---|---|",
    ]
    for g, name, what, dur, price in price_rows():
        lines.append(f"| {g} | {name} | {what} | {dur} | Rp{rp(price)} |")
    lines += ["", "Catatan: FBM = Full Body Massage. Paket Ibu Hamil & Ibu Nifas sudah termasuk FREE Totok Wajah 30 menit.", "",
              "## Cara reservasi", "",
              f"1. Chat admin via WhatsApp {BIZ['phoneDisplay']} atau isi form di {SITE}/#reservasi (sebutkan paket, durasi, tanggal & jam, alamat).",
              "2. Admin mengirim konfirmasi: paket, durasi, terapis, jadwal, harga paket, biaya transport, total.",
              "3. Pelanggan mengecek lalu share lokasi Google Maps.",
              "4. Terapis datang; tekanan pijat bisa disesuaikan.", "",
              "## Tanya jawab", ""]
    for f in DATA["faq"]:
        lines += [f"### {f['q']}", "", f["a"], ""]
    lines += ["## Halaman", "", f"- [Beranda & daftar harga]({SITE}/)", f"- [Kebijakan privasi]({SITE}/privasi.html)", ""]
    return "\n".join(lines)


def head_block() -> str:
    """GTM + search-engine verification tags, placed high in <head> of every public page."""
    site = DATA.get("site", {})
    out = []
    ver_ = site.get("verification", {})
    if ver_.get("google"):
        out.append(f'<meta name="google-site-verification" content="{e(ver_["google"])}">')
    if ver_.get("bing"):
        out.append(f'<meta name="msvalidate.01" content="{e(ver_["bing"])}">')
    if site.get("gtm"):
        out.append(f'<script src="/assets/js/analytics.js?v={ver(PUB / "assets/js/analytics.js")}"></script>')
        out.append(f'<script async src="https://www.googletagmanager.com/gtm.js?id={e(site["gtm"])}"></script>')
    return "\n  ".join(out)


def put_head_block(html: str) -> str:
    block = f"<!--BUILD:head-->{head_block()}<!--/BUILD:head-->"
    pat = re.compile(r"<!--BUILD:head-->.*?<!--/BUILD:head-->", re.S)
    if pat.search(html):
        return pat.sub(lambda m: block, html)
    vp = re.search(r'<meta name="viewport"[^>]*>\n', html)
    if not vp:
        raise SystemExit("viewport meta not found")
    return html[:vp.end()] + "  " + block + "\n" + html[vp.end():]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--date", help="tanggal pembaruan (YYYY-MM-DD), default hari ini")
    a = ap.parse_args()
    updated = dt.date.fromisoformat(a.date) if a.date else dt.date.today()

    idx = PUB / "index.html"
    s = idx.read_text(encoding="utf-8")
    blocks = {
        "css": f'<link rel="stylesheet" href="/assets/css/style.css?v={ver(PUB / "assets/css/style.css")}">',
        "js": f'<script src="/assets/js/main.js?v={ver(PUB / "assets/js/main.js")}" defer></script>',
        "jsonld": jsonld(updated),
        "signature": render_signature(),
        "family": render_family(),
        "pricetable": render_pricetable(updated),
        "faq": render_faq(),
        "data": render_data(),
        "updated": f"Info harga diperbarui {e(tanggal_id(updated))}.",
    }
    for name, content in blocks.items():
        pat = re.compile(rf"<!--BUILD:{name}-->.*?<!--/BUILD:{name}-->", re.S)
        if not pat.search(s):
            raise SystemExit(f"marker BUILD:{name} not found in index.html")
        s = pat.sub(lambda m: f"<!--BUILD:{name}-->{content}<!--/BUILD:{name}-->", s)
    s = put_head_block(s)
    idx.write_text(s, encoding="utf-8")

    # Same catalogue for the PHP backend (server-side price lookup for leads)
    (PUB / "app" / "aurea.json").write_text((ROOT / "data" / "aurea.json").read_text(encoding="utf-8"), encoding="utf-8")

    # Version the stylesheet on the secondary pages too (CSS is cached for a year)
    css_v = ver(PUB / "assets/css/style.css")
    for page in ("privasi.html", "404.html"):
        fp = PUB / page
        t = re.sub(r'/assets/css/style\.css(\?v=\w+)?"', f'/assets/css/style.css?v={css_v}"', fp.read_text(encoding="utf-8"))
        fp.write_text(put_head_block(t), encoding="utf-8")

    # IndexNow key file (lets Bing, Yandex, Seznam, Naver... be pinged on updates)
    key = DATA.get("site", {}).get("indexnow_key", "")
    if key:
        (PUB / f"{key}.txt").write_text(key, encoding="utf-8")

    (PUB / "llms.txt").write_text(llms_txt(updated), encoding="utf-8")
    pages = [("/", "1.0"), ("/privasi.html", "0.3")]
    urls = "".join(f"  <url><loc>{SITE}{p}</loc><lastmod>{updated.isoformat()}</lastmod><priority>{pr}</priority></url>\n"
                   for p, pr in pages)
    (PUB / "sitemap.xml").write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
        + urls + "</urlset>\n", encoding="utf-8")
    print(f"built index.html ({len(s) // 1024} KB), llms.txt, sitemap.xml — updated {updated}")


if __name__ == "__main__":
    main()
