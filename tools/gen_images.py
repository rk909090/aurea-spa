"""Generate AUREA Home SPA landing-page images via OpenRouter (GPT Image 2.5 Sunburst).

Usage:  python tools/gen_images.py [name ...]
Reads OPENROUTER_API_KEY from the environment. Writes to source-img/raw/ (then run tools/optimize.py).
"""
import base64
import json
import os
import sys
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

MODEL = "openai/gpt-image-2.5-sunburst"
URL = "https://openrouter.ai/api/v1/images"
ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "source-img" / "raw"
OUT.mkdir(parents=True, exist_ok=True)

STYLE = (
    "Premium editorial spa photography, warm golden candlelight, deep midnight navy and "
    "charcoal shadows with soft champagne-gold highlights, shallow depth of field, calm and "
    "elegant mood, natural realistic skin, tasteful and modest (towel draped, no nudity), "
    "Indonesian/Southeast Asian people, no text, no letters, no logos, no watermark."
)

STYLE_SAFE = (
    "Premium editorial spa photography, warm golden candlelight, deep midnight navy and "
    "charcoal shadows with soft champagne-gold highlights, shallow depth of field, calm and "
    "elegant mood, no text, no letters, no logos, no watermark."
)

JOBS = {
    "hero": ("2048x1152", "A professional female massage therapist giving a relaxing back massage "
             "to a woman lying face-down on a portable massage bed with crisp white towels, set "
             "inside a cozy, tidy modern Indonesian home bedroom in the evening. Frangipani "
             "flowers, small candles, a wooden tray with massage oil bottles. The therapist "
             "wears a neat dark uniform. Wide cinematic composition with the subjects on the "
             "right third and calm dark negative space on the left. " + STYLE),
    "fbm": ("1024x1280", "Close-up of a massage therapist's two hands, glistening with warm "
            "massage oil, resting on a person's shoulder that is covered by a thick white spa "
            "towel; a small amber oil bottle and a frangipani flower in the foreground. " + STYLE_SAFE),
    "scrub": ("1024x1280", "Still life of a carved wooden bowl filled with golden traditional "
              "Indonesian lulur body scrub, a wooden spatula, rice grains, turmeric pieces, "
              "frangipani flowers and a folded white towel on a dark wooden spa tray. " + STYLE_SAFE),
    "facial": ("1024x1280", "Facial acupressure (totok wajah) treatment: therapist's fingertips "
               "gently pressing points on the forehead and cheeks of a relaxed woman with closed "
               "eyes lying on white towels, hair wrapped in a towel. " + STYLE),
    "mask": ("1024x1280", "A relaxed woman with closed eyes wearing a natural cream facial mask, "
             "lying on white towels, hair wrapped, cucumber-free minimal styling, bowl of mask "
             "and brush beside her. " + STYLE),
    "reflexology": ("1024x1280", "Foot reflexology: therapist's hands pressing the sole of a "
                    "relaxed person's foot resting on a white towel, warm oil, frangipani. " + STYLE),
    "head": ("1024x1280", "Head massage: therapist's fingers massaging the scalp and temples of a "
             "relaxed woman lying on white towels with eyes closed. " + STYLE),
    "back": ("1024x1280", "Deep relaxing back massage: therapist's palms gliding along a relaxed "
             "man's upper back and shoulder blades, white towel draped at the waist. " + STYLE),
    "kerokan": ("1024x1280", "Traditional Indonesian kerokan wellness ritual setup: an old coin, a "
                "small glass bottle of balm oil, a wooden bowl and folded white towel on a dark "
                "wooden tray beside a massage bed, still life, no person visible. " + STYLE),
    "hamil": ("1024x1280", "Prenatal massage: a calm pregnant woman lying comfortably on her side "
              "supported by pillows, wearing a soft modest top, a therapist gently massaging her "
              "shoulder. Soft, safe, caring atmosphere. " + STYLE),
    "nifas": ("1024x1280", "Postpartum care: a calm young mother in modest comfortable clothes "
              "relaxing on a bed with white linens while a therapist massages her shoulders, "
              "a sleeping newborn in a bassinet softly blurred in the background. " + STYLE),
    "anak": ("1024x1280", "Gentle kids massage: a happy relaxed child about 6 years old in "
             "a plain t-shirt lying on a soft white towel while a caring therapist gently "
             "massages the child's arm, mother sitting nearby smiling, bright cozy home. " + STYLE),
    "bayi": ("1024x1280", "Gentle baby massage: caring adult hands softly massaging a smiling "
             "baby's legs with a little oil, baby lying on a soft white blanket wearing a diaper, "
             "warm soft light. " + STYLE),
    "arrive": ("1024x1280", "A friendly professional female massage therapist in a neat dark "
               "uniform standing at the front door of an Indonesian home in the evening, carrying "
               "a folded portable massage bed and a tidy spa bag, smiling and welcoming. " + STYLE),
}

ORNAMENT = (
    "1024x1024",
    "Elegant fine line-art illustration of frangipani and lily flowers with leaves arranged as a "
    "decorative corner ornament, thin champagne-gold metallic lines only, no fill, isolated on a "
    "fully transparent background, no text.",
)


def generate(name: str, size: str, prompt: str, transparent: bool = False) -> str:
    body = {
        "model": MODEL,
        "prompt": prompt,
        "size": size,
        "quality": "high",
        "output_format": "png" if transparent else "jpeg",
    }
    if transparent:
        body["background"] = "transparent"
    else:
        body["output_compression"] = 92
    req = urllib.request.Request(
        URL,
        data=json.dumps(body).encode("utf-8"),
        headers={
            "Authorization": "Bearer " + os.environ["OPENROUTER_API_KEY"],
            "Content-Type": "application/json",
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=600) as resp:
            data = json.loads(resp.read())
    except urllib.error.HTTPError as e:
        return f"{name}: HTTP {e.code} {e.read()[:400]!r}"
    except Exception as e:  # noqa: BLE001
        return f"{name}: ERROR {e}"
    items = data.get("data") or []
    if not items or not items[0].get("b64_json"):
        return f"{name}: no image in response {json.dumps(data)[:400]}"
    ext = "png" if transparent else "jpg"
    path = OUT / f"{name}.{ext}"
    path.write_bytes(base64.b64decode(items[0]["b64_json"]))
    cost = (data.get("usage") or {}).get("cost")
    return f"{name}: OK {path.name} cost={cost}"


def main(names):
    jobs = []
    for n in names:
        if n == "ornament":
            jobs.append((n, ORNAMENT[0], ORNAMENT[1], True))
        else:
            jobs.append((n, JOBS[n][0], JOBS[n][1], False))
    with ThreadPoolExecutor(max_workers=5) as ex:
        for line in ex.map(lambda j: generate(*j), jobs):
            print(line, flush=True)


if __name__ == "__main__":
    main(sys.argv[1:] or list(JOBS) + ["ornament"])
