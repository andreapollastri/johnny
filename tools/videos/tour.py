"""The tour of the real panel: screenshots of the running demo, a camera, a cursor and captions.

python3 tour.py [scene ...]   renders every scene (or the named ones) into scenes/, then joins them.
python3 tour.py --still N T    writes still-N-T.jpg: scene N at T seconds, to look at before rendering.
"""
import math, os, subprocess, sys
VID = os.environ.get('VID_DIR', '/tmp/johnny-video')
import cairocffi as cairo
import cv2
import numpy as np

W, H, FPS = 1920, 1080, 30
SRC = VID + '/frames'
OUT = VID + '/scenes'
XF = 0.45  # crossfade into each scene, seconds
INK, BG, ACC, MARK = (0x12, 0x15, 0x1c), (0xf7, 0xf8, 0xfa), (0xfb, 0x92, 0x3c), (0xfd, 0xba, 0x74)
os.makedirs(OUT, exist_ok=True)


def rgb(c):
    return tuple(v / 255 for v in c)


def ease(t):
    t = min(1, max(0, t))
    return t * t * (3 - 2 * t)


# Scenes: img, duration, cam from/to [scale, fx, fy], cursor from/to (fractions of the picture), click time, caption.
SCENES = [
    dict(kind='title', dur=3.4),
    dict(img='01-login', dur=4.2, cam=([1, .5, .5], [1.75, .25, .55]), cur=([.40, .30], [.244, .647]), click=3.1,
         cap='Sign in with a password, a passkey or your company’s single sign-on.'),
    dict(img='02-dashboard', dur=4.6, cam=([1, .5, .5], [1.35, .4, .42]), cur=([.244, .647], [.298, .29]),
         cap='The dashboard: what the node stores, the disk left, the largest buckets.'),
    dict(img='03-buckets', dur=4.8, cam=([1.15, .5, .5], [1.6, .3, .5]), cur=([.5, .3], [.127, .412]), click=None,
         cap='Mirrors sit under their bucket, in brown. Public buckets wear a blue tag.'),
    dict(img='04-preview', dur=4.6, cam=([1, .5, .5], [1.45, .78, .55]), cur=([.3, .6], [.760, .955]), click=3.9,
         cap='A real file browser: previews, links that expire, rename and move.'),
    dict(img='05-usage', dur=5.2, cam=([1.2, .32, .25], [1.2, .32, .72]), cur=([.25, .45], [.18, .9]),
         cap='Every bucket has its charts: storage and S3 calls, from 24 hours to 30 days.'),
    dict(img='06-public', dur=5.2, cam=([1.05, .5, .45], [1.55, .35, .5]), cur=([.6, .3], [.255, .517]),
         cap='Public buckets: Johnny’s address or your own domain, HTTPS and a cache you can purge.'),
    dict(img='07-mirror', dur=5.4, cam=([1.05, .5, .45], [1.5, .45, .48]), cur=([.5, .7], [.563, .496]),
         cap='A mirror that a stolen key cannot erase, with days of history behind it.'),
    dict(img='08-checks', dur=4.8, cam=([1.05, .55, .5], [1.45, .62, .55]), cur=([.8, .3], [.647, .524]),
         cap='Backup checks: last night’s folder is there, the dump has a size, the archive opens.'),
    dict(img='09-bell', dur=4.6, cam=([1.5, .82, .2], [1.12, .47, .42]), cur=([.885, .039], [.469, .287]), click=0.7,
         cap='When something is wrong, Johnny says so: the bell, email, Slack, Discord, Telegram.'),
    dict(img='10-users', dur=4.6, cam=([1.05, .55, .5], [1.45, .55, .6]), cur=([.917, .235], [.606, .635]),
         cap='Admins run the server. Users see their own buckets, and use S3 — nothing else.'),
    dict(img='11-confirm', dur=4.2, cam=([1.0, .5, .5], [1.7, .5, .56]), cur=([.5, .8], [.613, .625]),
         cap='What cannot be undone asks first: type the name to confirm.'),
    dict(img='12-dark', dur=3.8, cam=([1.0, .5, .5], [1.25, .5, .45]), cur=None,
         cap='Light or dark, as you like it.'),
    dict(kind='outro', dur=4.4),
]


def text(ctx, s, size, weight=cairo.FONT_WEIGHT_NORMAL, family='Geist'):
    ctx.select_font_face(family, cairo.FONT_SLANT_NORMAL, weight)
    ctx.set_font_size(size)
    class E: pass
    e = E(); ext = ctx.text_extents(s); e.x_advance = ext[4]
    return e


def surface_to_bgr(surf):
    a = np.ndarray((surf.get_height(), surf.get_stride() // 4, 4), np.uint8, surf.get_data())[:, :surf.get_width()]
    return a[..., :3].copy(), a[..., 3].copy()


def rounded(ctx, x, y, w, h, r):
    ctx.new_sub_path()
    ctx.arc(x + w - r, y + r, r, -math.pi / 2, 0)
    ctx.arc(x + w - r, y + h - r, r, 0, math.pi / 2)
    ctx.arc(x + r, y + h - r, r, math.pi / 2, math.pi)
    ctx.arc(x + r, y + r, r, math.pi, 3 * math.pi / 2)
    ctx.close_path()


def logo(ctx, x, y, s):
    """The Johnny mark: a dark rounded square with a cube outline."""
    ctx.set_source_rgb(*rgb(INK))
    rounded(ctx, x, y, s, s, s * .24)
    ctx.fill()
    cx, cy, r = x + s / 2, y + s / 2, s * .27
    pts = [(cx, cy - r), (cx + r * .87, cy - r / 2), (cx + r * .87, cy + r / 2), (cx, cy + r), (cx - r * .87, cy + r / 2), (cx - r * .87, cy - r / 2)]
    ctx.set_source_rgb(*rgb(ACC))
    ctx.set_line_width(s * .065)
    ctx.set_line_join(cairo.LINE_JOIN_ROUND)
    ctx.move_to(*pts[0])
    for p in pts[1:]:
        ctx.line_to(*p)
    ctx.close_path()
    ctx.move_to(*pts[5]); ctx.line_to(cx, cy); ctx.line_to(*pts[1])
    ctx.move_to(cx, cy); ctx.line_to(*pts[3])
    ctx.stroke()


def caption_sprite(s):
    """The caption pill, drawn once per scene."""
    surf = cairo.ImageSurface(cairo.FORMAT_ARGB32, W, 140)
    ctx = cairo.Context(surf)
    e = text(ctx, s, 34, cairo.FONT_WEIGHT_BOLD if False else cairo.FONT_WEIGHT_NORMAL)
    pw, ph = e.x_advance + 76, 74
    x, y = (W - pw) / 2, 34
    ctx.set_source_rgba(*rgb(INK), .92)
    rounded(ctx, x, y, pw, ph, ph / 2)
    ctx.fill()
    ctx.set_source_rgb(*rgb(ACC))
    ctx.arc(x + 30, y + ph / 2, 6, 0, 2 * math.pi)
    ctx.fill()
    ctx.set_source_rgb(1, 1, 1)
    text(ctx, s, 34)
    ctx.move_to(x + 50, y + ph / 2 + 12)
    ctx.show_text(s)
    surf.flush()
    return surface_to_bgr(surf)


def cursor_sprite():
    surf = cairo.ImageSurface(cairo.FORMAT_ARGB32, 64, 80)
    ctx = cairo.Context(surf)
    ctx.translate(8, 6)
    ctx.scale(1.55, 1.55)
    pts = [(0, 0), (0, 28), (7, 21.5), (11.5, 32), (16, 30), (11.6, 20), (21, 20)]
    ctx.move_to(*pts[0])
    for p in pts[1:]:
        ctx.line_to(*p)
    ctx.close_path()
    ctx.set_source_rgb(*rgb(INK)); ctx.fill_preserve()
    ctx.set_source_rgb(1, 1, 1); ctx.set_line_width(2.2); ctx.set_line_join(cairo.LINE_JOIN_ROUND); ctx.stroke()
    surf.flush()
    return surface_to_bgr(surf)


def blend(dst, sprite, alpha, x, y, opacity=1.0):
    h, w = alpha.shape
    x0, y0 = max(0, x), max(0, y)
    x1, y1 = min(dst.shape[1], x + w), min(dst.shape[0], y + h)
    if x1 <= x0 or y1 <= y0:
        return
    sx, sy = x0 - x, y0 - y
    a = alpha[sy:sy + y1 - y0, sx:sx + x1 - x0].astype(np.uint16)
    if opacity < 1:
        a = (a * int(opacity * 256)) >> 8
    s = sprite[sy:sy + y1 - y0, sx:sx + x1 - x0].astype(np.uint16)  # premultiplied by cairo
    d = dst[y0:y1, x0:x1].astype(np.uint16)
    k = int(opacity * 256)
    out = ((s * k) >> 8) + ((d * (255 - a[..., None])) // 255)
    dst[y0:y1, x0:x1] = np.clip(out, 0, 255).astype(np.uint8)


CURSOR = None
PICS = {}


def pic(name):
    if name not in PICS:
        PICS[name] = cv2.imread(f'{SRC}/{name}.jpg')
    return PICS[name]


def card(kind):
    surf = cairo.ImageSurface(cairo.FORMAT_RGB24, W, H)
    ctx = cairo.Context(surf)
    ctx.set_source_rgb(*rgb(BG)); ctx.paint()
    # a faint dotted grid, as on the site's hero
    ctx.set_source_rgba(*rgb(INK), .06)
    for gx in range(0, W, 36):
        for gy in range(0, H, 36):
            ctx.arc(gx + 18, gy + 18, 1.6, 0, 2 * math.pi); ctx.fill()
    if kind == 'title':
        logo(ctx, W / 2 - 60, 270, 120)
        ctx.set_source_rgb(*rgb(INK))
        e = text(ctx, 'Johnny', 112, cairo.FONT_WEIGHT_BOLD)
        ctx.move_to((W - e.x_advance) / 2, 560); ctx.show_text('Johnny')
        s = 'a tour of the real panel'
        e = text(ctx, s, 76, cairo.FONT_WEIGHT_BOLD, 'Caveat')
        x, y = (W - e.x_advance) / 2, 680
        ctx.set_source_rgba(*rgb(MARK), .85)
        ctx.rectangle(x - 14, y - 46, e.x_advance + 28, 58); ctx.fill()
        ctx.set_source_rgb(*rgb(INK)); ctx.move_to(x, y); ctx.show_text(s)
        s = 'Recorded on the local demo: a real Garage node, real buckets, real data.'
        e = text(ctx, s, 32)
        ctx.set_source_rgb(*rgb((0x5d, 0x66, 0x75))); ctx.move_to((W - e.x_advance) / 2, 800); ctx.show_text(s)
    else:
        logo(ctx, W / 2 - 50, 240, 100)
        ctx.set_source_rgb(*rgb(INK))
        for s, y in [('Your own S3.', 500), ('Nothing to rent.', 630)]:
            e = text(ctx, s, 108, cairo.FONT_WEIGHT_BOLD)
            ctx.move_to((W - e.x_advance) / 2, y); ctx.show_text(s)
        s = 'johnny.web.ap.it'
        e = text(ctx, s, 46, family='Geist Mono')
        x = (W - e.x_advance) / 2
        ctx.set_source_rgb(*rgb(INK)); rounded(ctx, x - 34, 718, e.x_advance + 68, 84, 42); ctx.fill()
        ctx.set_source_rgb(*rgb(ACC)); ctx.move_to(x, 774); ctx.show_text(s)
        s = 'Open source, MIT · one script on Ubuntu'
        e = text(ctx, s, 32)
        ctx.set_source_rgb(*rgb((0x5d, 0x66, 0x75))); ctx.move_to((W - e.x_advance) / 2, 880); ctx.show_text(s)
    surf.flush()
    return surface_to_bgr(surf)[0]


CARDS = {}


def frame(i, t):
    """Scene i at t seconds, without the crossfade."""
    global CURSOR
    sc = SCENES[i]
    if sc.get('kind'):
        if sc['kind'] not in CARDS:
            CARDS[sc['kind']] = card(sc['kind'])
        img = CARDS[sc['kind']]
        # a slow push-in
        z = 1 + 0.035 * ease(t / sc['dur'])
        M = np.float32([[z, 0, W / 2 * (1 - z)], [0, z, H / 2 * (1 - z)]])
        return cv2.warpAffine(img, M, (W, H), flags=cv2.INTER_LINEAR, borderValue=BG[::-1])
    src = pic(sc['img'])
    sh, sw = src.shape[:2]
    u = ease((t - 0.25) / (sc['dur'] - 0.9))
    a, b = sc['cam']
    s = a[0] + (b[0] - a[0]) * u
    fx = a[1] + (b[1] - a[1]) * u
    fy = a[2] + (b[2] - a[2]) * u
    vw, vh = sw / s, sh / s
    cx = min(max(fx * sw, vw / 2), sw - vw / 2)
    cy = min(max(fy * sh, vh / 2), sh - vh / 2)
    k = W / vw
    M = np.float32([[k, 0, W / 2 - cx * k], [0, k, H / 2 - cy * k]])
    out = cv2.warpAffine(src, M, (W, H), flags=cv2.INTER_AREA if k < 1 else cv2.INTER_LINEAR, borderMode=cv2.BORDER_REPLICATE)
    if sc.get('cur'):
        if CURSOR is None:
            CURSOR = cursor_sprite()
        p0, p1 = sc['cur']
        click = sc.get('click')
        end = (click if click else sc['dur'] - 0.9)
        v = ease((t - 0.35) / max(0.5, end - 0.6))
        px = p0[0] + (p1[0] - p0[0]) * v
        py = p0[1] + (p1[1] - p0[1]) * v
        # a gentle arc
        py -= math.sin(v * math.pi) * 0.03
        ox, oy = px * sw * k + M[0, 2], py * sh * k + M[1, 2]
        if click and t >= click:
            r = (t - click) / 0.55
            if r < 1:
                ov = out.copy()
                cv2.circle(ov, (int(ox), int(oy)), int(14 + 46 * r), MARK[::-1], 6, cv2.LINE_AA)
                cv2.addWeighted(ov, 1 - r, out, r, 0, out)
        press = 1.0
        if click and click <= t < click + 0.18:
            press = 0.9
        spr, al = CURSOR
        if press != 1.0:
            spr = cv2.resize(spr, None, fx=press, fy=press, interpolation=cv2.INTER_AREA)
            al = cv2.resize(al, None, fx=press, fy=press, interpolation=cv2.INTER_AREA)
        blend(out, spr, al, int(ox - 8), int(oy - 6))
    if sc.get('cap'):
        if 'capspr' not in sc:
            sc['capspr'] = caption_sprite(sc['cap'])
        spr, al = sc['capspr']
        o = ease((t - 0.3) / 0.4) * (1 - ease((t - sc['dur'] + 0.35) / 0.3))
        if o > 0:
            blend(out, spr, al, 0, H - 150 + int(12 * (1 - o)), o)
    return out


def full(i, t):
    """Scene i at t seconds, faded in from the end of the scene before."""
    f = frame(i, t)
    if i > 0 and t < XF:
        prev = frame(i - 1, SCENES[i - 1]['dur'])
        w = ease(t / XF)
        f = cv2.addWeighted(f, w, prev, 1 - w, 0)
    return f


def render(i):
    sc = SCENES[i]
    n = round(sc['dur'] * FPS)
    tmp, final = f'{OUT}/s{i:02d}.part.mp4', f'{OUT}/s{i:02d}.mp4'
    cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'bgr24', '-s', f'{W}x{H}', '-r', str(FPS), '-i', '-',
           '-c:v', 'libx264', '-crf', '20', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-r', str(FPS), tmp]
    p = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    for j in range(n):
        p.stdin.write(full(i, j / FPS).tobytes())
    p.stdin.close()
    if p.wait() == 0:
        os.replace(tmp, final)
        print(f's{i:02d}', end=' ', flush=True)
    else:
        sys.exit(f'scene {i} failed')


if __name__ == '__main__':
    if len(sys.argv) > 1 and sys.argv[1] == '--still':
        i, t = int(sys.argv[2]), float(sys.argv[3])
        cv2.imwrite(f'{VID}/still-{i}-{t}.jpg', full(i, t), [cv2.IMWRITE_JPEG_QUALITY, 88])
        sys.exit()
    todo = [int(a) for a in sys.argv[1:]] or range(len(SCENES))
    for i in todo:
        render(i)
    with open(f'{OUT}/list.txt', 'w') as f:
        for i in range(len(SCENES)):
            f.write(f"file 's{i:02d}.mp4'\n")
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', f'{OUT}/list.txt', '-c', 'copy', '-movflags', '+faststart', VID + '/tour.mp4'], check=True)
    print('\n' + VID + '/tour.mp4')
