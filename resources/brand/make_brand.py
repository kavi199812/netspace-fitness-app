"""Turn the two supplied WebP logos into clean transparent PNGs, plus favicon and app icons."""
from pathlib import Path

from PIL import Image, ImageDraw

PROJ = Path(r"C:\Users\User\Desktop\fitness-pwa")
SOURCE_KEEP = PROJ / "resources" / "brand"  # the original artwork, kept for regenerating
SRC = {
    "light": SOURCE_KEEP / "logo-on-light.webp",  # navy mark, for light pages
    "dark": SOURCE_KEEP / "logo-on-dark.webp",    # pale mark, for dark pages
}
BRAND = PROJ / "public" / "brand"
ICONS = PROJ / "public" / "icons"
ICONS.mkdir(parents=True, exist_ok=True)
SOURCE_KEEP.mkdir(parents=True, exist_ok=True)

marks = {}
for theme, path in SRC.items():
    im = Image.open(path).convert("RGBA")
    alpha = im.getchannel("A")
    levels = len(set(alpha.getdata()))
    box = alpha.point(lambda v: 255 if v > 8 else 0).getbbox()
    print(f"{theme}: {im.size}, alpha levels={levels}, mark box={box}")

    mark = im.crop(box)                      # tight crop around the mark

    # The artwork is one flat color; the lossy WebP added faint blotches. Paint the whole mark in its
    # median opaque color and keep the (smooth) alpha, so the edges stay clean.
    solid = sorted(p[:3] for p in mark.getdata() if p[3] > 240)
    color = solid[len(solid) // 2]
    flat = Image.new("RGBA", mark.size, color + (255,))
    # The lossy alpha also wobbles a little inside the solid part: make solid = fully opaque, keep the soft edge.
    flat.putalpha(mark.getchannel("A").point(lambda v: 255 if v >= 235 else (0 if v <= 3 else v)))
    mark = flat
    marks[theme] = mark
    print(f"  flat color: #{color[0]:02x}{color[1]:02x}{color[2]:02x}")

    # Header logo: tight, transparent, 320 px tall is plenty for retina.
    h = 320
    w = round(mark.width * h / mark.height)
    mark.resize((w, h), Image.LANCZOS).save(BRAND / f"logo-on-{theme}.png", optimize=True)
    print(f"  wrote logo-on-{theme}.png {w}x{h}")

BG = (10, 10, 10, 255)  # #0a0a0a, same as the dark theme


def icon(name, size, mark_width_fraction, radius_fraction=0.0):
    canvas = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    bg = Image.new("RGBA", (size, size), BG)
    if radius_fraction:
        mask = Image.new("L", (size, size), 0)
        ImageDraw.Draw(mask).rounded_rectangle((0, 0, size - 1, size - 1), radius=int(size * radius_fraction), fill=255)
        canvas.paste(bg, (0, 0), mask)
    else:
        canvas = bg

    mark = marks["dark"]
    mw = round(size * mark_width_fraction)
    mh = round(mark.height * mw / mark.width)
    resized = mark.resize((mw, mh), Image.LANCZOS)
    canvas.alpha_composite(resized, ((size - mw) // 2, (size - mh) // 2))
    canvas.save(ICONS / name, optimize=True)
    print(f"  {name:24} {size}x{size}")


print("icons:")
icon("favicon-48.png", 48, 0.62, 0.22)
icon("apple-touch-icon.png", 180, 0.54)
icon("icon-192.png", 192, 0.56)
icon("icon-512.png", 512, 0.56)
icon("icon-maskable-512.png", 512, 0.46)  # extra margin: Android may crop the edges
