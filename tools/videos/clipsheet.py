# Draws every shot of tools/docs-site/clips.php as the site’s player frames it: python3 tools/videos/clipsheet.py [clip …]
# Emulates the site's clip player: the stage (16:10) for every shot, the cursor, the caption.
import json, subprocess, sys
from PIL import Image, ImageDraw, ImageFont
import os
root = os.path.abspath(os.path.join(os.path.dirname(__file__), '../..'))
out = os.environ.get('VID_DIR', '/tmp/johnny-video')
os.makedirs(out, exist_ok=True)
clips = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(require "tools/docs-site/clips.php");'], cwd=root))
font = ImageFont.load_default(15)
SW, SH = 640, 400
names = sys.argv[1:] or list(clips)
for n in names:
    shots = clips[n]['shots']
    sheet = Image.new('RGB', (SW * 2 + 30, (SH + 60) * ((len(shots) + 1) // 2) + 10), 'white')
    for i, s in enumerate(shots):
        p = f"{root}/docs/img/{s['img']}.jpg"
        img = Image.open(p if os.path.exists(p) else f"{root}/docs/img/shots/{s['img']}.webp").convert('RGB')
        sc, fx, fy = s['cam']
        iw = SW * sc; ih = iw * img.height / img.width
        tx = SW / 2 - fx * iw; ty = SH / 2 - fy * ih
        tx = min(0, max(SW - iw, tx)); ty = min(0, max(min(0, SH - ih), ty))
        big = img.resize((int(iw), int(ih)))
        stage = Image.new('RGB', (SW, SH), (230, 230, 230)); stage.paste(big, (int(tx), int(ty)))
        d = ImageDraw.Draw(stage)
        if s.get('cur'):
            cx, cy = tx + s['cur'][0] * iw, ty + s['cur'][1] * ih
            d.polygon([(cx, cy), (cx, cy + 20), (cx + 5, cy + 15), (cx + 9, cy + 23), (cx + 12, cy + 21), (cx + 8, cy + 14), (cx + 15, cy + 14)], fill='black', outline='white')
            if s.get('click'): d.ellipse([cx - 14, cy - 14, cx + 14, cy + 14], outline=(234, 88, 12), width=3)
        x, y = 10 + (i % 2) * (SW + 10), 10 + (i // 2) * (SH + 60)
        sheet.paste(stage, (x, y))
        d2 = ImageDraw.Draw(sheet)
        d2.text((x, y + SH + 4), f"{i+1}. [{s['img']}] {s['cap']}"[:95], fill='black', font=font)
        if len(s['cap']) > 80: d2.text((x, y + SH + 24), s['cap'][80:175], fill='black', font=font)
    sheet.save(f'{out}/clip-{n}.jpg', quality=80)
    print(n, sheet.size)
