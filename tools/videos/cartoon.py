"""The cartoon: why a mirror bucket matters. Drawn with cairo, one file per scene, joined with -c copy.

python3 cartoon.py [scene ...]   python3 cartoon.py --still T
"""
import math, os, subprocess, sys
VID = os.environ.get('VID_DIR', '/tmp/johnny-video')
import cairocffi as cairo
import numpy as np

W, H, FPS = 1920, 1080, 30
OUT = VID + '/cartoon'
os.makedirs(OUT, exist_ok=True)

INK = (0x12 / 255, 0x15 / 255, 0x1c / 255)
BG = (0xf7 / 255, 0xf8 / 255, 0xfa / 255)
MUTED = (0x5d / 255, 0x66 / 255, 0x75 / 255)
LINE = (0xe3 / 255, 0xe7 / 255, 0xee / 255)
ACC = (0xfb / 255, 0x92 / 255, 0x3c / 255)
MARK = (0xfd / 255, 0xba / 255, 0x74 / 255)
RED = (0xdc / 255, 0x26 / 255, 0x26 / 255)
GREEN = (0x15 / 255, 0x80 / 255, 0x3d / 255)
BROWN = (0x7c / 255, 0x3f / 255, 0x1d / 255)
BLUE = (0x1d / 255, 0x4e / 255, 0xd8 / 255)

SCENES = [  # start, end, caption
    (-2.8, 0.0, None),
    (0.0, 6.5, 'Every night at 02:00, server A sends its backup to Johnny.'),
    (6.5, 13.0, 'Johnny copies it to a mirror: no key can write there, and each day is kept.'),
    (13.0, 19.5, 'One night, server A is hacked — and its S3 key goes with it.'),
    (19.5, 26.5, 'The attacker empties the bucket. The mirror says no.'),
    (26.5, 33.0, 'Johnny notices, and tells you right away.'),
    (33.0, 40.0, 'You bring back last night from the mirror. On your own server.'),
    (40.0, 48.5, None),
]
END = SCENES[-1][1]


def clamp(v, a=0.0, b=1.0):
    return max(a, min(b, v))


def ease(t):
    t = clamp(t)
    return t * t * (3 - 2 * t)


def pop(t):
    """0→1 with a little overshoot."""
    t = clamp(t)
    if t >= 1:
        return 1.0
    c = 1.9
    t -= 1
    return 1 + (c + 1) * t ** 3 + c * t ** 2


def span(t, a, d):
    return clamp((t - a) / d)


def rr(c, x, y, w, h, r):
    c.new_sub_path()
    c.arc(x + w - r, y + r, r, -math.pi / 2, 0)
    c.arc(x + w - r, y + h - r, r, 0, math.pi / 2)
    c.arc(x + r, y + h - r, r, math.pi / 2, math.pi)
    c.arc(x + r, y + r, r, math.pi, 3 * math.pi / 2)
    c.close_path()


def font(c, size, bold=False, family='Geist'):
    c.select_font_face(family, cairo.FONT_SLANT_NORMAL, cairo.FONT_WEIGHT_BOLD if bold else cairo.FONT_WEIGHT_NORMAL)
    c.set_font_size(size)


def tw(c, s):
    return c.text_extents(s)[4]


def centered(c, s, x, y):
    c.move_to(x - tw(c, s) / 2, y)
    c.show_text(s)


def scaled(c, x, y, s):
    c.save()
    c.translate(x, y)
    c.scale(max(s, 0.001), max(s, 0.001))


def shadow(c, x, y, w, h, r, a=0.10):
    for i, k in enumerate([14, 8, 3]):
        c.set_source_rgba(0, 0, 0, a / (i + 1.5))
        rr(c, x - k / 3, y + k / 2, w + k * 2 / 3, h + k / 3, r + k / 3)
        c.fill()


def cube(c, cx, cy, r, color, lw):
    pts = [(cx, cy - r), (cx + r * .87, cy - r / 2), (cx + r * .87, cy + r / 2), (cx, cy + r), (cx - r * .87, cy + r / 2), (cx - r * .87, cy - r / 2)]
    c.set_source_rgb(*color)
    c.set_line_width(lw)
    c.set_line_join(cairo.LINE_JOIN_ROUND)
    c.move_to(*pts[0])
    for p in pts[1:]:
        c.line_to(*p)
    c.close_path()
    c.move_to(*pts[5]); c.line_to(cx, cy); c.line_to(*pts[1])
    c.move_to(cx, cy); c.line_to(*pts[3])
    c.stroke()


def logo(c, x, y, s):
    c.set_source_rgb(*INK)
    rr(c, x, y, s, s, s * .24)
    c.fill()
    cube(c, x + s / 2, y + s / 2, s * .27, ACC, s * .065)


def server(c, cx, cy, s, hacked):
    """A rack server; hacked turns it red."""
    scaled(c, cx, cy, s)
    w, h = 250, 330
    x, y = -w / 2, -h / 2
    shadow(c, x, y, w, h, 22)
    col = tuple(INK[i] + (RED[i] - INK[i]) * hacked for i in range(3))
    c.set_source_rgb(1, 1, 1)
    rr(c, x, y, w, h, 22); c.fill()
    c.set_source_rgb(*col); c.set_line_width(5)
    rr(c, x, y, w, h, 22); c.stroke()
    for i in range(3):
        uy = y + 28 + i * 98
        c.set_source_rgb(*BG)
        rr(c, x + 24, uy, w - 48, 74, 12); c.fill()
        c.set_source_rgb(*col); c.set_line_width(3.5)
        rr(c, x + 24, uy, w - 48, 74, 12); c.stroke()
        for j in range(3):
            c.set_source_rgb(*col)
            c.rectangle(x + 46, uy + 22 + j * 12, 92, 4); c.fill()
        led = tuple(GREEN[k] + (RED[k] - GREEN[k]) * hacked for k in range(3))
        c.set_source_rgb(*led)
        c.arc(x + w - 56, uy + 37, 9, 0, 2 * math.pi); c.fill()
    c.restore()


def doc(c, cx, cy, s, label=None, color=ACC):
    scaled(c, cx, cy, s)
    w, h = 64, 80
    c.set_source_rgba(0, 0, 0, .08)
    rr(c, -w / 2 + 3, -h / 2 + 6, w, h, 8); c.fill()
    c.set_source_rgb(1, 1, 1)
    c.move_to(-w / 2, -h / 2 + 8); c.line_to(w / 2 - 18, -h / 2); c.line_to(w / 2, -h / 2 + 18); c.line_to(w / 2, h / 2); c.line_to(-w / 2, h / 2); c.close_path()
    c.fill_preserve()
    c.set_source_rgb(*INK); c.set_line_width(4); c.set_line_join(cairo.LINE_JOIN_ROUND); c.stroke()
    c.set_source_rgb(*color)
    for i in range(3):
        c.rectangle(-w / 2 + 12, -h / 2 + 26 + i * 14, (w - 24) * (1 if i < 2 else .6), 6); c.fill()
    if label:
        font(c, 24, family='Geist Mono')
        c.set_source_rgb(*MUTED)
        centered(c, label, 0, h / 2 + 34)
    c.restore()


def bucket(c, cx, cy, s, label, files, tag=None, locked=0.0, shake=0.0, empty=0.0, tick=0.0):
    """A bucket with the files in it (files may be fractional while they arrive)."""
    scaled(c, cx + math.sin(shake * 40) * 10 * (1 - shake) * (shake > 0), cy, s)
    tw_, bw, h = 200, 150, 190
    c.set_source_rgba(0, 0, 0, .08)
    c.move_to(-tw_ / 2 + 6, -h / 2 + 12); c.line_to(tw_ / 2 + 6, -h / 2 + 12); c.line_to(bw / 2 + 6, h / 2 + 12); c.line_to(-bw / 2 + 6, h / 2 + 12); c.close_path(); c.fill()
    # files peeking out of the top
    n = files
    for i in range(int(math.ceil(n))):
        a = clamp(n - i)
        if a <= 0:
            continue
        fx = -60 + (i % 4) * 40
        fy = -h / 2 - 10 - (i // 4) * 26 + (1 - a) * 60
        c.save(); c.translate(fx, fy); c.rotate((i % 3 - 1) * .12)
        c.set_source_rgb(1, 1, 1); rr(c, -18, -26, 36, 48, 5); c.fill_preserve()
        c.set_source_rgb(*INK); c.set_line_width(3); c.stroke()
        c.set_source_rgb(*ACC); c.rectangle(-10, -14, 20, 4); c.fill(); c.rectangle(-10, -5, 14, 4); c.fill()
        c.restore()
    c.set_source_rgb(1, 1, 1)
    c.move_to(-tw_ / 2, -h / 2); c.line_to(tw_ / 2, -h / 2); c.line_to(bw / 2, h / 2); c.line_to(-bw / 2, h / 2); c.close_path()
    c.fill_preserve()
    c.set_source_rgb(*INK); c.set_line_width(5); c.set_line_join(cairo.LINE_JOIN_ROUND); c.stroke()
    c.save(); c.scale(1, .22)
    c.arc(0, -h / 2 / .22, tw_ / 2, 0, 2 * math.pi)
    c.restore()
    c.set_source_rgb(*BG); c.fill_preserve()
    c.set_source_rgb(*INK); c.set_line_width(5); c.stroke()
    # the band
    c.set_source_rgb(*(BROWN if tag else ACC))
    c.move_to(-tw_ / 2 + 12, -10); c.line_to(tw_ / 2 - 12, -10); c.line_to(tw_ / 2 - 15, 14); c.line_to(-tw_ / 2 + 15, 14); c.close_path(); c.fill()
    if empty > 0:
        font(c, 30, True, 'Caveat')
        c.set_source_rgba(*RED, empty)
        centered(c, 'empty!', 0, 62)
    if tick > 0:
        scaled(c, 0, 62, pop(tick))
        c.set_source_rgb(*GREEN); c.arc(0, 0, 26, 0, 2 * math.pi); c.fill()
        c.set_source_rgb(1, 1, 1); c.set_line_width(6); c.set_line_cap(cairo.LINE_CAP_ROUND)
        c.move_to(-11, 1); c.line_to(-3, 9); c.line_to(12, -8); c.stroke()
        c.restore()
    font(c, 30, True)
    c.set_source_rgb(*INK)
    centered(c, label, 0, h / 2 + 52)
    if tag:
        font(c, 22, True)
        t = 'mirror'
        w = tw(c, t) + 26
        c.set_source_rgb(*BROWN); rr(c, -w / 2, h / 2 + 66, w, 34, 17); c.fill()
        c.set_source_rgb(1, 1, 1); centered(c, t, 0, h / 2 + 90)
    if locked > 0:
        scaled(c, tw_ / 2 - 6, -h / 2 + 34, pop(locked))
        c.set_source_rgb(*INK); c.set_line_width(7)
        c.new_path(); c.arc(0, -14, 17, math.pi, 0); c.stroke()
        c.set_source_rgb(*ACC); rr(c, -26, -14, 52, 42, 9); c.fill()
        c.set_source_rgb(*INK); c.set_line_width(4); rr(c, -26, -14, 52, 42, 9); c.stroke()
        c.arc(0, 6, 5, 0, 2 * math.pi); c.fill()
        c.restore()
    c.restore()


def attacker(c, cx, cy, s, look=0.0):
    scaled(c, cx, cy, s)
    c.set_source_rgba(0, 0, 0, .1)
    c.save(); c.scale(1, .25); c.arc(0, 130 / .25, 90, 0, 2 * math.pi); c.restore(); c.fill()
    # hoodie body
    c.set_source_rgb(*INK)
    c.move_to(-95, 128); c.curve_to(-95, 40, -60, 10, 0, 10); c.curve_to(60, 10, 95, 40, 95, 128); c.close_path(); c.fill()
    # hood
    c.arc(0, -40, 70, 0, 2 * math.pi); c.fill()
    c.set_source_rgb(0x2a / 255, 0x2f / 255, 0x3a / 255)
    c.save(); c.scale(1, 1.08); c.arc(0, -30 / 1.08, 47, 0, 2 * math.pi); c.restore(); c.fill()
    # eyes
    c.set_source_rgb(*ACC)
    for ex in (-17, 17):
        c.save(); c.translate(ex + look * 6, -30); c.scale(1, .55); c.arc(0, 0, 9, 0, 2 * math.pi); c.restore(); c.fill()
    # a laptop
    c.set_source_rgb(*MUTED); rr(c, -60, 70, 120, 14, 4); c.fill()
    c.set_source_rgb(0x2a / 255, 0x2f / 255, 0x3a / 255)
    c.move_to(-50, 70); c.line_to(-40, 20); c.line_to(40, 20); c.line_to(50, 70); c.close_path(); c.fill()
    c.set_source_rgb(*RED); c.arc(0, 45, 6, 0, 2 * math.pi); c.fill()
    c.restore()


def key(c, cx, cy, s, rot=0.0):
    c.new_path()
    scaled(c, cx, cy, s)
    c.rotate(rot)
    c.set_source_rgb(*ACC); c.set_line_width(4)
    c.arc(-26, 0, 22, 0, 2 * math.pi); c.fill_preserve()
    c.set_source_rgb(*INK); c.stroke()
    c.set_source_rgb(*BG); c.arc(-30, 0, 8, 0, 2 * math.pi); c.fill()
    c.set_source_rgb(*ACC); c.rectangle(-6, -8, 60, 16); c.fill()
    c.rectangle(34, 8, 10, 14); c.fill(); c.rectangle(18, 8, 8, 10); c.fill()
    c.set_source_rgb(*INK)
    c.move_to(-6, -8); c.line_to(54, -8); c.line_to(54, 8); c.line_to(44, 8); c.line_to(44, 22); c.line_to(34, 22); c.line_to(34, 8)
    c.line_to(26, 8); c.line_to(26, 18); c.line_to(18, 18); c.line_to(18, 8); c.line_to(-6, 8); c.stroke()
    font(c, 18, True, 'Geist Mono')
    c.restore()


def card(c, x, y, w, title, sub, color):
    h = 108
    shadow(c, x, y, w, h, 18, .14)
    c.set_source_rgb(1, 1, 1); rr(c, x, y, w, h, 18); c.fill()
    c.set_source_rgb(*LINE); c.set_line_width(2); rr(c, x, y, w, h, 18); c.stroke()
    c.set_source_rgb(*color); c.arc(x + 40, y + 40, 10, 0, 2 * math.pi); c.fill()
    font(c, 30, True); c.set_source_rgb(*INK); c.move_to(x + 66, y + 50); c.show_text(title)
    font(c, 25); c.set_source_rgb(*MUTED); c.move_to(x + 66, y + 86); c.show_text(sub)


def dashed(c, x0, y0, x1, y1, prog, color=MUTED, curve=-80):
    """A dashed arc from (x0, y0) to (x1, y1), drawn up to prog."""
    if prog <= 0:
        return None
    pts = []
    mx, my = (x0 + x1) / 2, (y0 + y1) / 2 + curve
    for i in range(61):
        u = i / 60 * prog
        pts.append(((1 - u) ** 2 * x0 + 2 * (1 - u) * u * mx + u * u * x1, (1 - u) ** 2 * y0 + 2 * (1 - u) * u * my + u * u * y1))
    c.set_source_rgb(*color); c.set_line_width(4); c.set_dash([14, 12]); c.set_line_cap(cairo.LINE_CAP_ROUND)
    c.move_to(*pts[0])
    for p in pts[1:]:
        c.line_to(*p)
    c.stroke(); c.set_dash([])
    return pts[-1]


def along(x0, y0, x1, y1, u, curve=-80):
    mx, my = (x0 + x1) / 2, (y0 + y1) / 2 + curve
    return (1 - u) ** 2 * x0 + 2 * (1 - u) * u * mx + u * u * x1, (1 - u) ** 2 * y0 + 2 * (1 - u) * u * my + u * u * y1


def stamp(c, cx, cy, s, text, color, rot=-.12):
    scaled(c, cx, cy, s)
    c.rotate(rot)
    font(c, 40, True, 'Geist Mono')
    w = tw(c, text) + 44
    c.set_source_rgb(1, 1, 1); rr(c, -w / 2, -36, w, 72, 12); c.fill()
    c.set_source_rgb(*color); c.set_line_width(5); rr(c, -w / 2, -36, w, 72, 12); c.stroke()
    centered(c, text, 0, 14)
    c.restore()


def caption(c, t):
    for a, b, s in SCENES:
        if s and a <= t < b:
            o = ease((t - a - .25) / .45) * (1 - ease((t - b + .45) / .35))
            if o <= 0:
                return
            font(c, 62, True, 'Caveat')
            w = tw(c, s)
            x, y = (W - w) / 2, 990 + (1 - o) * 14
            c.set_source_rgba(*MARK, .75 * o)
            c.move_to(x - 16, y - 8); c.line_to(x + w + 16, y - 14); c.line_to(x + w + 12, y + 12); c.line_to(x - 12, y + 16); c.close_path(); c.fill()
            c.set_source_rgba(*INK, o)
            c.move_to(x, y); c.show_text(s)
            return


def background():
    surf = cairo.ImageSurface(cairo.FORMAT_RGB24, W, H)
    c = cairo.Context(surf)
    c.set_source_rgb(*BG); c.paint()
    c.set_source_rgba(*INK, .07)
    for gx in range(0, W, 40):
        for gy in range(0, H, 40):
            c.arc(gx + 20, gy + 20, 1.7, 0, 2 * math.pi); c.fill()
    surf.flush()
    return np.ndarray((H, surf.get_stride() // 4, 4), np.uint8, surf.get_data()).copy()


BGARR = background()
SX, SY = 470, 470          # server A
JX, JY, JW, JH = 900, 205, 900, 640   # Johnny's panel
B1 = (1130, 520)            # backups
B2 = (1570, 520)            # backups-mirror
AX, AY = 190, 690           # the attacker
DAYS = ['Mon', 'Tue', 'Wed']


def intro(t):
    """Before the story: its title, then a fade into the first frame."""
    surf = cairo.ImageSurface(cairo.FORMAT_RGB24, W, H, data=bytearray(BGARR.tobytes()), stride=BGARR.shape[1] * 4)
    c = cairo.Context(surf)
    o = ease((t + 2.8) / .5)
    logo(c, W / 2 - 46, 330, 92)
    font(c, 110, True, 'Caveat'); s_ = 'The night a key was stolen'
    w = tw(c, s_); x, y = (W - w) / 2, 590
    c.set_source_rgba(*MARK, .8 * o)
    c.move_to(x - 20, y - 14); c.line_to(x + w + 20, y - 22); c.line_to(x + w + 16, y + 18); c.line_to(x - 16, y + 22); c.close_path(); c.fill()
    c.set_source_rgba(*INK, o); c.move_to(x, y); c.show_text(s_)
    font(c, 38); c.set_source_rgba(*MUTED, o)
    centered(c, 'why Johnny keeps a mirror of your backups', W / 2, 690)
    surf.flush()
    out = np.ndarray((H, surf.get_stride() // 4, 4), np.uint8, surf.get_data())[:, :W, :3].copy()
    k = ease((t + 0.5) / .5)
    if k > 0:
        out = (out.astype(np.float32) * (1 - k) + draw(0.0).astype(np.float32) * k).astype(np.uint8)
    return out


def draw(t):
    if t < 0:
        return intro(t)
    arr = BGARR.copy()
    surf = cairo.ImageSurface(cairo.FORMAT_RGB24, W, H, data=bytearray(arr.tobytes()), stride=arr.shape[1] * 4)
    c = cairo.Context(surf)
    # Night falls for the attack, and lifts when last night comes back.
    night = ease((t - 12.9) / .7) * (1 - ease((t - 33.4) / .8))
    if night > 0:
        c.set_source_rgba(0x14 / 255, 0x18 / 255, 0x2c / 255, .78 * night); c.paint()
        c.set_source_rgba(1, .96, .85, night); c.arc(90, 92, 26, 0, 2 * math.pi); c.fill()
        c.set_source_rgba(0x2a / 255, 0x30 / 255, 0x48 / 255, night); c.arc(103, 84, 24, 0, 2 * math.pi); c.fill()
        font(c, 44, True, 'Geist Mono'); c.set_source_rgba(*ACC, night); c.move_to(136, 108); c.show_text('02:14')
    fade_all = 1 - ease((t - 40.0) / .8)  # the story leaves for the badges

    if fade_all > 0:
        c.push_group()
        hacked = ease((t - 13.4) / .6)
        # Server A
        server(c, SX, SY, pop(span(t, .2, .7)), hacked)
        font(c, 30, True); c.set_source_rgb(*INK)
        o = span(t, .6, .4)
        lab = tuple(INK[k] + (1 - INK[k]) * night for k in range(3))
        sub = tuple(MUTED[k] + (0.8 - MUTED[k]) * night for k in range(3))
        c.set_source_rgba(*lab, o); centered(c, 'server A', SX, SY + 215)
        font(c, 25); c.set_source_rgba(*sub, o); centered(c, 'your website', SX, SY + 250)
        if hacked > 0:
            scaled(c, SX + 120, SY - 160, pop(span(t, 13.4, .5)))
            c.set_source_rgb(*RED); c.arc(0, 0, 32, 0, 2 * math.pi); c.fill()
            font(c, 44, True); c.set_source_rgb(1, 1, 1); centered(c, '!', 0, 15)
            c.restore()

        # Johnny's panel
        s = pop(span(t, .5, .7))
        if s > 0:
            c.save(); c.translate(JX + JW / 2, JY + JH / 2); c.scale(s, s); c.translate(-(JX + JW / 2), -(JY + JH / 2))
            shadow(c, JX, JY, JW, JH, 30, .08)
            c.set_source_rgb(1, 1, 1); rr(c, JX, JY, JW, JH, 30); c.fill()
            c.set_source_rgb(*LINE); c.set_line_width(3); rr(c, JX, JY, JW, JH, 30); c.stroke()
            logo(c, JX + 34, JY + 30, 58)
            font(c, 34, True); c.set_source_rgb(*INK); c.move_to(JX + 108, JY + 70); c.show_text('Johnny')
            font(c, 24, family='Geist Mono'); c.set_source_rgb(*MUTED); c.move_to(JX + 250, JY + 70); c.show_text('your own S3, on server B')
            c.restore()

        # the files in backups: three nights, then gone, then back
        files = 0.0
        for i, a in enumerate([2.0, 3.4, 4.8]):
            files += ease((t - a - 1.1) / .35)
        gone = ease((t - 21.6) / 1.4)
        back = ease((t - 36.2) / 1.2)
        files = files * (1 - gone) + 3 * back
        # the packets from server A
        for i, a in enumerate([2.0, 3.4, 4.8]):
            u = ease((t - a) / 1.1)
            if 0 < u < 1:
                px, py = along(SX + 140, SY - 60, B1[0], B1[1] - 110, u, -120)
                doc(c, px, py, 1, None)
        if t > 1.3:
            dashed(c, SX + 140, SY - 60, B1[0], B1[1] - 110, ease((t - 1.3) / .7), MUTED, -120)
            o = span(t, 1.4, .4) * (1 - span(t, 6.3, .4))
            if o > 0:
                font(c, 46, True, 'Geist Mono'); c.set_source_rgba(*INK, o)
                centered(c, '02:00', (SX + B1[0]) / 2 + 20, SY - 205)
                font(c, 30, True, 'Caveat'); c.set_source_rgba(*MUTED, o)
                centered(c, 'every night', (SX + B1[0]) / 2 + 20, SY - 165)

        shake = span(t, 24.1, 1.0) if 24.1 < t < 25.1 else 0
        bucket(c, *B1, pop(span(t, .9, .6)), 'backups', files, empty=ease((t - 22.8) / .4) * (1 - ease((t - 36.0) / .3)), tick=span(t, 37.8, .5))

        # the mirror
        mfiles = sum(ease((t - 7.6 - i * .45) / .5) for i in range(3))
        bucket(c, *B2, pop(span(t, 6.8, .6)), 'backups-mirror', mfiles, tag=True, locked=span(t, 9.4, .5), shake=shake)
        if 7.4 < t < 9.4:
            for i in range(3):
                u = ease((t - 7.4 - i * .45) / .6)
                if 0 < u < 1:
                    px, py = along(B1[0] + 60, B1[1] - 110, B2[0] - 60, B2[1] - 110, u, -90)
                    c.save(); c.translate(px, py); c.rotate(u * .4)
                    c.set_source_rgb(1, 1, 1); rr(c, -18, -26, 36, 48, 5); c.fill_preserve()
                    c.set_source_rgb(*INK); c.set_line_width(3); c.stroke(); c.restore()
        if t > 7.2:
            o = span(t, 7.2, .5)
            c.save(); c.set_source_rgba(*MUTED, o); c.set_line_width(4); c.set_dash([14, 12])
            c.move_to(B1[0] + 120, B1[1] - 30); c.line_to(B2[0] - 120, B2[1] - 30); c.stroke(); c.restore()
            c.set_source_rgba(*MUTED, o)
            c.move_to(B2[0] - 118, B2[1] - 30); c.line_to(B2[0] - 136, B2[1] - 42); c.line_to(B2[0] - 136, B2[1] - 18); c.close_path(); c.fill()
        # the history of the mirror
        for i, d in enumerate(DAYS):
            s = pop(span(t, 10.2 + i * .45, .5))
            if s <= 0:
                continue
            x, y = B2[0] - 150 + i * 100, 790
            scaled(c, x, y, s)
            hl = i == 1 and 34.0 < t
            c.set_source_rgb(*(MARK if hl else (1, 1, 1))); rr(c, -42, -26, 84, 52, 10); c.fill()
            c.set_source_rgb(*BROWN); c.set_line_width(3); rr(c, -42, -26, 84, 52, 10); c.stroke()
            font(c, 26, True); c.set_source_rgb(*INK); centered(c, d, 0, 9)
            c.restore()
        o = span(t, 11.6, .4)
        if o > 0:
            font(c, 30, True, 'Caveat'); c.set_source_rgba(*MUTED, o)
            c.move_to(B2[0] - 395, 800); c.show_text('history →')

        # the attacker and the stolen key
        a = pop(span(t, 14.2, .6)) * (1 - ease((t - 36.0) / .6))
        if a > 0:
            # the glow of a screen in the dark, so the figure reads at night
            g = cairo.RadialGradient(AX, AY - 10, 20, AX, AY - 10, 190)
            g.add_color_stop_rgba(0, *ACC, .35 * a * night); g.add_color_stop_rgba(1, *ACC, 0)
            c.set_source(g); c.arc(AX, AY - 10, 190, 0, 2 * math.pi); c.fill()
            attacker(c, AX, AY, a, look=math.sin(t * 2))
        u = ease((t - 15.2) / 1.3)
        if u <= 0 and t > 1.6:
            # the key server A uses, in its .env
            key(c, SX + 150, SY + 130, pop(span(t, 1.6, .5)) * .8, rot=-.3)
            font(c, 28, True, 'Caveat'); c.set_source_rgba(*MUTED, span(t, 1.9, .4))
            c.move_to(SX + 112, SY + 196); c.show_text('its S3 key, in .env')
        if 0 < u:
            kx, ky = along(SX + 150, SY + 130, AX + 40, AY - 140, u, -40)
            if t < 36:
                key(c, kx, ky, pop(span(t, 15.0, .4)), rot=u * 6.28 * (u < 1))
        # delete!
        if 20.0 < t < 23.4:
            p = ease((t - 20.0) / .8)
            dashed(c, AX + 70, AY - 160, B1[0] - 80, B1[1] - 40, p, RED, -260)
            if t > 20.8:
                stamp(c, 760, 255, pop(span(t, 20.8, .4)), 'DELETE *', RED)
        # files flying away
        if 21.6 < t < 23.5:
            for i in range(3):
                u = ease((t - 21.6 - i * .2) / 1.1)
                if 0 < u < 1:
                    c.save(); c.translate(B1[0] - 40 + i * 40 + u * (i - 1) * 260, B1[1] - 120 - u * 260 + u * u * 340); c.rotate(u * (i - 1) * 3)
                    c.set_source_rgba(1, 1, 1, 1 - u); rr(c, -18, -26, 36, 48, 5); c.fill_preserve()
                    c.set_source_rgba(*INK, 1 - u); c.set_line_width(3); c.stroke(); c.restore()
        # and the mirror says no
        if 23.6 < t < 26.4:
            p = ease((t - 23.6) / .6)
            back_ = ease((t - 24.2) / .5)
            dashed(c, AX + 70, AY - 160, B2[0] - 90, B2[1] - 60, p * (1 - back_ * .55), RED, -420)
            if t > 24.1:
                stamp(c, B2[0] - 20, B2[1] - 172, pop(span(t, 24.1, .4)), 'AccessDenied', INK, .08)

        # notifications
        for i, (title, sub, col) in enumerate([
            ('Backup check failed', 'backups: last night’s dump is missing', RED),
            ('Unusual activity', '2,418 deletes on backups in 3 minutes', ACC),
            ('Sent to you', 'the bell · email · Slack · Telegram', BLUE),
        ]):
            a_, b_ = 27.2 + i * .8, 33.2
            if a_ < t < b_ + .6:
                o = ease((t - a_) / .5) * (1 - ease((t - b_) / .5))
                card(c, W - 760 + (1 - o) * 420, 150 + i * 132, 700, title, sub, col)
        # restore
        if 34.2 < t < 38.4:
            p = ease((t - 34.2) / .8)
            dashed(c, B2[0] - 50, 760, B1[0] + 40, B1[1] + 100, p, GREEN, 120)
            for i in range(3):
                u = ease((t - 35.0 - i * .3) / .9)
                if 0 < u < 1:
                    px, py = along(B2[0] - 50, 760, B1[0] + 20, B1[1] - 110, u, 40)
                    c.save(); c.translate(px, py)
                    c.set_source_rgb(1, 1, 1); rr(c, -18, -26, 36, 48, 5); c.fill_preserve()
                    c.set_source_rgb(*GREEN); c.set_line_width(3); c.stroke(); c.restore()
        if t > 38.2:
            o = span(t, 38.2, .5)
            font(c, 34, True, 'Caveat'); c.set_source_rgba(*GREEN, o)
            c.move_to(B1[0] - 120, B1[1] + 190); c.show_text('restored, and the audit log says who did what')

        c.pop_group_to_source()
        c.paint_with_alpha(fade_all)

    # the end: why it is yours
    if t > 40.2:
        font(c, 76, True); c.set_source_rgba(*INK, span(t, 40.4, .5))
        centered(c, 'Your data stays on your server.', W / 2, 230)
        badges = ['On your own server', 'In the country you pick', 'Audit log', 'Backup checks',
                  'Mirrors no key can erase', 'Alerts that reach you', 'Updates every night', 'Open source, MIT']
        font(c, 30, True)
        widths = [tw(c, b) + 104 for b in badges]
        for i, b in enumerate(badges):
            s = pop(span(t, 41.0 + i * .22, .45))
            if s <= 0:
                continue
            row = i // 4
            ws = widths[row * 4:row * 4 + 4]
            x = (W - (sum(ws) + 28 * 3)) / 2 + sum(ws[:i % 4]) + 28 * (i % 4) + ws[i % 4] / 2
            y = 380 + row * 150
            w = ws[i % 4]
            scaled(c, x, y, s)
            font(c, 30, True)
            c.set_source_rgb(1, 1, 1); rr(c, -w / 2, -48, w, 96, 48); c.fill()
            c.set_source_rgb(*INK); c.set_line_width(4); rr(c, -w / 2, -48, w, 96, 48); c.stroke()
            c.set_source_rgb(*ACC); c.arc(-w / 2 + 44, 0, 11, 0, 2 * math.pi); c.fill()
            c.set_source_rgb(*INK); c.move_to(-w / 2 + 70, 11); c.show_text(b)
            c.restore()
        s = pop(span(t, 44.2, .6))
        if s > 0:
            scaled(c, W / 2, 790, s)
            logo(c, -232, -46, 92)
            font(c, 62, True); c.set_source_rgb(*INK); c.move_to(-118, 0); c.show_text('Johnny')
            font(c, 36, family='Geist Mono'); c.set_source_rgb(*ACC); c.move_to(-118, 46); c.show_text('johnny.web.ap.it')
            c.restore()
        o = span(t, 45.2, .6)
        if o > 0:
            font(c, 62, True, 'Caveat'); s_ = 'Your own S3. Nothing to rent.'
            w = tw(c, s_); x, y = (W - w) / 2, 990
            c.set_source_rgba(*MARK, .75 * o)
            c.move_to(x - 16, y - 8); c.line_to(x + w + 16, y - 14); c.line_to(x + w + 12, y + 12); c.line_to(x - 12, y + 16); c.close_path(); c.fill()
            c.set_source_rgba(*INK, o); c.move_to(x, y); c.show_text(s_)

    caption(c, t)
    surf.flush()
    out = np.ndarray((H, surf.get_stride() // 4, 4), np.uint8, surf.get_data())
    return out[:, :W, :3]


def render(i):
    a, b, _ = SCENES[i]
    n = round((b - a) * FPS)
    tmp, final = f'{OUT}/c{i:02d}.part.mp4', f'{OUT}/c{i:02d}.mp4'
    cmd = ['ffmpeg', '-y', '-loglevel', 'error', '-f', 'rawvideo', '-pix_fmt', 'bgr24', '-s', f'{W}x{H}', '-r', str(FPS), '-i', '-',
           '-c:v', 'libx264', '-crf', '20', '-preset', 'veryfast', '-pix_fmt', 'yuv420p', '-r', str(FPS), tmp]
    p = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    for j in range(n):
        p.stdin.write(np.ascontiguousarray(draw(a + j / FPS)).tobytes())
    p.stdin.close()
    if p.wait() == 0:
        os.replace(tmp, final)
        print(f'c{i:02d}', end=' ', flush=True)
    else:
        sys.exit(f'scene {i} failed')


if __name__ == '__main__':
    if len(sys.argv) > 1 and sys.argv[1] == '--still':
        import cv2
        for s in sys.argv[2:]:
            cv2.imwrite(f'{VID}/cstill-{s}.jpg', np.ascontiguousarray(draw(float(s))), [cv2.IMWRITE_JPEG_QUALITY, 88])
        sys.exit()
    todo = [int(a) for a in sys.argv[1:]] or range(len(SCENES))
    for i in todo:
        render(i)
    with open(f'{OUT}/list.txt', 'w') as f:
        for i in range(len(SCENES)):
            f.write(f"file 'c{i:02d}.mp4'\n")
    subprocess.run(['ffmpeg', '-y', '-loglevel', 'error', '-f', 'concat', '-safe', '0', '-i', f'{OUT}/list.txt', '-c', 'copy', '-movflags', '+faststart', VID + '/cartoon.mp4'], check=True)
    print('\n' + VID + '/cartoon.mp4')
