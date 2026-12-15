"""Cut the circular AUREA emblem from the client's poster (2.webp).
Usage: python tools/make_emblem.py <poster.webp> source-img/emblem.png"""
import sys
from PIL import Image, ImageDraw
src, dst = sys.argv[1], sys.argv[2]
im = Image.open(src).convert("RGBA")
cx, cy, r = 490, 369, 91
c = im.crop((cx - r, cy - r, cx + r, cy + r)).resize((416, 416), Image.LANCZOS)
mask = Image.new("L", (416 * 4, 416 * 4), 0)
ImageDraw.Draw(mask).ellipse((0, 0, 416 * 4 - 1, 416 * 4 - 1), fill=255)
mask = mask.resize((416, 416), Image.LANCZOS)
c.putalpha(mask)
c.save(dst)
print("saved", dst, c.size)
