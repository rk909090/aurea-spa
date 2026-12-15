# AUREA Home Spa — landing page & admin leads

Situs: **https://aureaspa.my.id** · Admin: **https://aureaspa.my.id/admin/**

Landing page pijat & spa panggilan AUREA Home Spa, dengan form reservasi yang
menyimpan leads ke MySQL lalu membuka WhatsApp admin, plus dashboard admin
berlogin untuk melihat dan menindaklanjuti leads.

## Struktur

```
data/aurea.json        SATU-SATUNYA sumber harga, paket, FAQ, kontak
public/                web root (dideploy ke public_html)
  index.html           landing page (blok <!--BUILD:...--> diisi tools/build.py)
  privasi.html, 404.html, robots.txt, sitemap.xml, llms.txt, site.webmanifest
  assets/              css, js, gambar (WebP)
  api/lead.php         POST lead dari form → MySQL
  api/click.php        hitung klik tombol WhatsApp (tanpa data pribadi)
  admin/               login, dashboard leads, ubah status, hapus lead, ekspor CSV, ganti password
  app/                 kode PHP privat + config (diblokir .htaccess)
tools/                 build, generator gambar (OpenRouter), optimasi gambar, config
source-img/            gambar mentah hasil generate (GPT Image 2.5 Sunburst)
```

## Mengubah harga / FAQ

1. Edit `data/aurea.json`.
2. `python tools/build.py` → memperbarui kartu paket, tabel harga, FAQ, JSON-LD
   schema, `llms.txt`, `sitemap.xml`, dan katalog harga server (`public/app/aurea.json`).
3. Deploy folder `public/`.

Harga lead selalu diambil server dari katalog, bukan dari browser.

## Pengembangan lokal

```bash
python tools/make_config.py          # butuh .secrets/secrets.json (tidak di-commit)
AUREA_CONFIG=$PWD/.secrets/config.dev.php php -S 127.0.0.1:8088 -t public   # SQLite lokal
```

## Deploy (Hostinger Cloud)

- Folder `public/` dideploy ke `public_html` situs aureaspa.my.id.
- `public/app/config.php` (kredensial DB, secret) dibuat oleh `tools/make_config.py`
  dan **tidak** ada di repo; ikut terunggah saat deploy dari komputer lokal.
- Tabel MySQL dibuat otomatis saat pertama kali dipakai.
- Admin pertama dibuat sekali lewat form di `https://aureaspa.my.id/admin/setup.php`
  (butuh kode setup dari `.secrets/ADMIN-SETUP.txt`; username & password dipilih sendiri).
  Setelah ada admin, halaman itu selalu 404.

## Keamanan

Password admin di-hash (`password_hash`), sesi cookie HttpOnly + SameSite=Strict,
CSRF token di semua form admin, batas 5 percobaan login gagal / 15 menit per IP,
rate limit lead & klik, honeypot anti-bot, IP hanya disimpan sebagai HMAC hash,
ekspor CSV dilindungi dari formula injection, header CSP/HSTS/nosniff.

## SEO / AEO / GEO

HTML statis untuk semua harga & FAQ (terbaca tanpa JavaScript), satu H1, JSON-LD
`@graph` (WebSite, HealthAndBeautyBusiness + makesOffer, WebPage, FAQPage),
ringkasan "answer-first", tabel harga lengkap, `llms.txt`, `robots.txt` yang
mengizinkan crawler AI, sitemap, canonical, Open Graph/Twitter, gambar WebP
responsif, hero `fetchpriority="high"`.
