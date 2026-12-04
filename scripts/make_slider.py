#!/usr/bin/env python3
"""Build eslider/slider.gif from every image inside eslider/ (sorted by file name).

Usage:  python scripts/make_slider.py            (needs: pip install pillow)
The README embeds the result, so the slider updates itself whenever images change.
"""
import re
import sys
from pathlib import Path
from PIL import Image

SRC = Path(__file__).resolve().parent.parent / "eslider"
OUT = SRC / "slider.gif"
W, H = 1000, 560            # canvas size
BG = (11, 21, 48)           # dark navy letterbox
SECONDS = 2.6               # time each image stays on screen
COLORS = 160                # fewer colors = smaller file
EXTS = {".png", ".jpg", ".jpeg", ".webp"}


def natural(p: Path):
    return [int(t) if t.isdigit() else t.lower() for t in re.split(r"(\d+)", p.name)]


def frame(path: Path) -> Image.Image:
    im = Image.open(path).convert("RGB")
    scale = min((W - 40) / im.width, (H - 40) / im.height, 1.6)
    im = im.resize((max(1, int(im.width * scale)), max(1, int(im.height * scale))), Image.LANCZOS)
    canvas = Image.new("RGB", (W, H), BG)
    canvas.paste(im, ((W - im.width) // 2, (H - im.height) // 2))
    return canvas.quantize(colors=COLORS, method=Image.MEDIANCUT, dither=Image.NONE)


def main() -> int:
    files = sorted((p for p in SRC.iterdir() if p.suffix.lower() in EXTS), key=natural)
    if not files:
        print("No images found in eslider/ - nothing to do.")
        return 0
    frames = [frame(p) for p in files]
    frames[0].save(OUT, save_all=True, append_images=frames[1:], duration=int(SECONDS * 1000), loop=0, optimize=True, disposal=2)
    print(f"Built {OUT.name} from {len(files)} images ({OUT.stat().st_size // 1024} KB)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
