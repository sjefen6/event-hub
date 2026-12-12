"""Render the iOS touch icon once when its appearance changes."""
import sys

from PIL import Image, ImageDraw, ImageFont

emoji, color = sys.argv[1:]
font = ImageFont.truetype("NotoColorEmoji.ttf", 109)
glyph = Image.new("RGBA", (136, 128))
ImageDraw.Draw(glyph).text((0, 0), emoji, font=font, embedded_color=True)
if not glyph.getbbox() or font.getlength(emoji) > 137:
    # The installed font doesn't support this emoji as a single glyph.
    sys.exit(2)

icon = Image.new("RGB", (180, 180), color)
icon.paste(glyph, (22, 26), glyph)
icon.save(sys.stdout.buffer, format="PNG")
