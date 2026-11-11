"""Erzeugt das Logo und die LoxBerry-Plugin-Icons im Stil von Senec2Lox / Nut2Lox / Fronius2Lox.

Aufruf (aus dem Repo-Ordner):  python tools/make_logo.py
Benoetigt Pillow. Schrift: Arial Bold (Windows) bzw. DejaVu Sans Bold.

Ausgabe:
  docs/logo/heizoel2lox.png                     gruener, runder LoxBerry-Stil
  heizoel2lox/icons/icon_{64,128,256,512}.png    dasselbe als Plugin-Icons

Links ein Heizoeltank mit Oeltropfen (eigene, schematische Darstellung), rechts der Miniserver (wie bei Senec2Lox), dazwischen ein Pfeil,
darunter der Name "Heizoel2Lox".
"""
import math
import os
from PIL import Image, ImageDraw, ImageFont, ImageOps

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SS = 4  # Supersampling

G_LIGHT, G_DARK = (141, 198, 63), (63, 125, 16)        # Gruenverlauf
LABEL = "Heizoel2Lox"
LABEL_WIDTH = 310      # Breite der Beschriftung im 512er-Raster
LABEL_BASE = 352       # Grundlinie
OX, OY = -15, 29         # Verschiebung der ganzen Gruppe (Drucker, Miniserver, Name): Mittelpunkt der Gruppe (x 99..429, y 101..352) liegt im Kreismittelpunkt (256, 256)

PRINTER = (102, 104, 208, 272)             # x1, y1, x2, y2 (Tank mit Deckel)
MINISERVER = (270, 152, 426, 240)          # x1, y1, x2, y2 (gruenes Gehaeuse, Draufsicht)
LINK_Y = 196                               # Verbindungslinie (Mitte beider Geraete)
LINK_X = (214, 256)


def miniserver_shapes():
    """Miniserver als gruenes Gehaeuse (Draufsicht), identisch zu Senec2Lox.

    Formen: ("rrect", x1, y1, x2, y2, radius, rgba) | ("circle", cx, cy, r, rgba) | ("ellipse", cx, cy, rx, ry, rgba) | ("line", x1, y1, x2, y2, breite, rgba)
    """
    x1, y1, x2, y2 = MINISERVER
    white = (255, 255, 255, 255)
    green = (104, 190, 64, 255)
    dark = (38, 48, 38, 255)
    teal, orange, blue = (38, 172, 172, 255), (242, 140, 28, 255), (40, 120, 200, 255)
    red = (226, 42, 72, 255)
    sh = []
    sh.append(("rrect", x1 + 70, y1 - 15, x1 + 98, y1 + 6, 0, white))
    sh.append(("rrect", x1 + 72, y1 - 13, x1 + 96, y1 + 6, 0, teal))
    sh.append(("rrect", x1 + 116, y1 - 15, x1 + 134, y1 + 6, 0, white))
    sh.append(("rrect", x1 + 118, y1 - 13, x1 + 132, y1 + 6, 0, orange))
    for i, c in enumerate((orange, blue, white)):
        tx = x1 + 12 + i * 15
        sh.append(("rrect", tx - 2, y2 - 4, tx + 10, y2 + 16, 0, white))
        sh.append(("rrect", tx, y2 - 4, tx + 8, y2 + 14, 0, c))
    sh.append(("rrect", x1 + 78, y2 - 6, x2 - 6, y2 + 12, 0, white))
    sh.append(("rrect", x1 + 80, y2 - 4, x2 - 8, y2 + 10, 0, red))
    for i in range(12):
        sh.append(("circle", x1 + 88 + i * 5.6, y2 + 3, 1.6, white))
    sh.append(("rrect", x1 - 3, y1 - 3, x2 + 3, y2 + 3, 2, white))
    sh.append(("rrect", x1, y1, x2, y2, 0, green))
    sh.append(("rrect", x1 + 52, y1 + 36, x2 - 14, y1 + 46, 0, dark))
    sh.append(("rrect", x1 + 60, y1 + 39, x1 + 92, y1 + 43, 0, (200, 210, 200, 255)))
    sh.append(("rrect", x2 - 50, y1 + 39, x2 - 22, y1 + 43, 0, (120, 135, 120, 255)))
    return sh


def printer_shapes():
    """Heizoeltank als flaches Icon: Deckel mit Stutzen, bernsteinfarbener Koerper mit dunklem Sockelband, Fuellstandsanzeige und Oeltropfen."""
    x1, y1, x2, y2 = PRINTER
    cx = (x1 + x2) / 2
    white = (255, 255, 255, 255)
    amber = (242, 167, 27, 255)
    amber_dark = (205, 128, 12, 255)
    graphite = (64, 68, 76, 255)
    oil = (44, 32, 22, 255)
    sh = []
    # Stutzen mit Deckel oben
    sh.append(("rrect", cx - 19, y1 - 3, cx + 19, y1 + 38, 6, white))
    sh.append(("rrect", cx - 16, y1, cx + 16, y1 + 38, 4, graphite))
    sh.append(("rrect", cx - 24, y1 + 4, cx + 24, y1 + 17, 6, white))
    sh.append(("rrect", cx - 21, y1 + 7, cx + 21, y1 + 14, 3, (226, 232, 240, 255)))
    # Koerper mit weissem Rand
    ty1 = y1 + 34
    sh.append(("rrect", x1 - 3, ty1 - 3, x2 + 3, y2 + 3, 26, white))
    sh.append(("rrect", x1, ty1, x2, y2, 23, amber))
    sh.append(("rrect", x1, y2 - 38, x2, y2, 23, amber_dark))
    sh.append(("rrect", x1, y2 - 38, x2, y2 - 22, 0, amber_dark))
    # Fuellstandsanzeige rechts
    sh.append(("rrect", x2 - 27, ty1 + 18, x2 - 13, y2 - 48, 5, white))
    sh.append(("rrect", x2 - 25, ty1 + 20, x2 - 15, y2 - 50, 4, (74, 58, 40, 255)))
    sh.append(("rrect", x2 - 25, ty1 + 62, x2 - 15, y2 - 50, 4, oil))
    # Oeltropfen
    dx, dy = cx - 10, ty1 + 78
    sh.append(("poly", [(dx, dy - 40), (dx - 6, dy - 28), (dx - 17, dy - 10), (dx - 19, dy + 4), (dx - 14, dy + 17), (dx, dy + 24), (dx + 14, dy + 17), (dx + 19, dy + 4), (dx + 17, dy - 10), (dx + 6, dy - 28)], white))
    sh.append(("poly", [(dx, dy - 35), (dx - 5, dy - 25), (dx - 14, dy - 9), (dx - 16, dy + 3), (dx - 12, dy + 14), (dx, dy + 20), (dx + 12, dy + 14), (dx + 16, dy + 3), (dx + 14, dy - 9), (dx + 5, dy - 25)], oil))
    sh.append(("circle", dx - 7, dy + 3, 4, (255, 255, 255, 190)))
    return sh


def _font(px: int) -> ImageFont.FreeTypeFont:
    for path in (r"C:\Windows\Fonts\arialbd.ttf", "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
                 "/Library/Fonts/Arial Bold.ttf"):
        if os.path.exists(path):
            return ImageFont.truetype(path, px)
    return ImageFont.load_default()


def label_px() -> float:
    """Schriftgroesse, bei der LABEL genau LABEL_WIDTH breit ist."""
    f = _font(200)
    try:
        w = ImageDraw.Draw(Image.new("L", (10, 10))).textlength(LABEL, font=f)
    except Exception:
        return 60.0
    return 200 * LABEL_WIDTH / w if w else 60.0


def render(size: int) -> Image.Image:
    k = size * SS / 512.0
    S = size * SS
    D = int(480 * k)
    off = int(16 * k)

    # Kreis mit Radialverlauf (Lichtpunkt oben links)
    g = Image.radial_gradient("L").resize((int(1.8 * D), int(1.8 * D)), Image.BICUBIC)
    left, top = int(0.9 * D - 0.40 * D), int(0.9 * D - 0.34 * D)
    g = g.crop((left, top, left + D, top + D))
    disc = ImageOps.colorize(g, G_LIGHT, G_DARK).convert("RGBA")
    mask = Image.new("L", (D, D), 0)
    ImageDraw.Draw(mask).ellipse((0, 0, D - 1, D - 1), fill=255)
    img = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    img.paste(disc, (off, off), mask)

    ov = Image.new("RGBA", (S, S), (0, 0, 0, 0))
    d = ImageDraw.Draw(ov)

    def r(x1, y1, x2, y2):
        return [x1 * k, y1 * k, x2 * k, y2 * k]

    # dezenter Glanz oben und feiner Innenring
    d.ellipse(r(60, 24, 452, 250), fill=(255, 255, 255, 34))
    d.ellipse(r(34, 34, 478, 478), outline=(255, 255, 255, 70), width=max(1, int(3 * k)))

    def draw(shapes):
        for sh in shapes:
            if sh[0] == "rrect":
                _, x1, y1, x2, y2, rad, c = sh
                d.rounded_rectangle(r(x1 + OX, y1 + OY, x2 + OX, y2 + OY), radius=rad * k, fill=c)
            elif sh[0] == "circle":
                _, cx, cy, rr, c = sh
                d.ellipse(r(cx - rr + OX, cy - rr + OY, cx + rr + OX, cy + rr + OY), fill=c)
            elif sh[0] == "poly":
                _, pts, c = sh
                d.polygon([((px + OX) * k, (py + OY) * k) for px, py in pts], fill=c)
            elif sh[0] == "ellipse":
                _, cx, cy, rx, ry, c = sh
                d.ellipse(r(cx - rx + OX, cy - ry + OY, cx + rx + OX, cy + ry + OY), fill=c)
            else:
                _, x1, y1, x2, y2, w, c = sh
                d.line([((x1 + OX) * k, (y1 + OY) * k), ((x2 + OX) * k, (y2 + OY) * k)], fill=c, width=max(1, int(w * k)))

    draw(printer_shapes())
    draw(miniserver_shapes())
    # Verbindung mit Pfeilspitze (Drucker -> Miniserver)
    ly = (LINK_Y + OY) * k
    d.line([((LINK_X[0] + OX) * k, ly), ((LINK_X[1] - 4 + OX) * k, ly)], fill="white", width=int(7 * k))
    d.polygon([((LINK_X[1] + 8 + OX) * k, ly), ((LINK_X[1] - 6 + OX) * k, ly - 11 * k),
               ((LINK_X[1] - 6 + OX) * k, ly + 11 * k)], fill="white")
    # Beschriftung: Name in einer Zeile
    font = _font(int(label_px() * k))
    d.text((256 * k, (LABEL_BASE + OY) * k), LABEL, font=font, fill="white", anchor="ms")
    img = Image.alpha_composite(img, ov)
    return img.resize((size, size), Image.LANCZOS)


if __name__ == "__main__":
    logo_dir = os.path.join(ROOT, "docs", "logo")
    icon_dir = os.path.join(ROOT, "heizoel2lox", "icons")
    os.makedirs(logo_dir, exist_ok=True)
    os.makedirs(icon_dir, exist_ok=True)
    render(512).save(os.path.join(logo_dir, "heizoel2lox.png"))
    for s in (64, 128, 256, 512):
        render(s).save(os.path.join(icon_dir, "icon_%d.png" % s))
    print("Logo und Icons geschrieben")
