"""Resize raw generated images (source-img/raw) into web-ready variants in public/assets/img/.

Usage: python tools/optimize.py
"""
from pathlib import Path
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
RAW = ROOT / "source-img" / "raw"
OUT = ROOT / "public" / "assets" / "img"
PUB = ROOT / "public"
OUT.mkdir(parents=True, exist_ok=True)


def resize_w(im, w):
    h = round(im.height * w / im.width)
    return im.resize((w, h), Image.LANCZOS)


hero = Image.open(RAW / "hero.jpg").convert("RGB")
for w in (900, 1600, 2048):
    resize_w(hero, w).save(OUT / f"hero-{w}.webp", quality=80, method=6)

# Open Graph / social share image: 1200x630 crop of the hero (subjects sit on the right).
og_h = 630
og = resize_w(hero, round(hero.width * og_h / hero.height))  # height 630
left = max(0, og.width - 1200 - 40)
og.crop((left, 0, left + 1200, og_h)).save(OUT / "og-aurea.jpg", quality=84, optimize=True, progressive=True)

cards = "fbm scrub facial mask reflexology head back kerokan hamil nifas anak bayi arrive".split()
for n in cards:
    im = Image.open(RAW / f"{n}.jpg").convert("RGB")
    for w in (600, 800):
        resize_w(im, w).save(OUT / f"{n}-{w}.webp", quality=78, method=6)

orn = Image.open(RAW / "ornament.png").convert("RGBA")
orn.resize((600, 600), Image.LANCZOS).save(OUT / "ornament-600.webp", quality=82, method=6)

# Brand emblem cut from the client's own poster (see tools/make_emblem.py)
emb = Image.open(ROOT / "source-img" / "emblem.png").convert("RGBA")
for s in (96, 192, 512):
    emb.resize((s, s), Image.LANCZOS).save(OUT / f"emblem-{s}.png", optimize=True)
# apple-touch-icon must be opaque
bg = Image.new("RGBA", (180, 180), (11, 21, 38, 255))
bg.alpha_composite(emb.resize((180, 180), Image.LANCZOS))
bg.convert("RGB").save(PUB / "apple-touch-icon.png", optimize=True)
emb.resize((48, 48), Image.LANCZOS).save(PUB / "favicon.ico", sizes=[(48, 48), (32, 32), (16, 16)])

total = sum(p.stat().st_size for p in OUT.glob("*.*"))
print("web assets:", len(list(OUT.glob("*.*"))), "files,", round(total / 1024), "KB")
