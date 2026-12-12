# The videos of the site

`docs/media/tour.mp4` and `docs/media/cartoon.mp4`, made with these scripts.

- **tour** — a minute in the real panel: screenshots of the [local demo](../../demo/README.md), with a
  camera, a cursor and captions drawn over them.
- **cartoon** — the night server A is hacked: a stolen key empties the backup bucket, the mirror says
  no, Johnny tells you, last night comes back. Drawn with cairo.

They need Python 3 with `cairocffi`, `numpy` and `opencv-python`, ffmpeg, Playwright with Chrome,
and the fonts of the site (Geist, Geist Mono, Caveat — `tools/docs-site/assets/fonts/`) installed for
fontconfig. Everything goes to `$VID_DIR` (default `/tmp/johnny-video`).

```bash
bash demo/up.sh
cd tools/videos
CHROME_PATH=/usr/bin/google-chrome node frames.mjs   # 12 frames of the demo, 2560×1440
python3 tour.py                                      # $VID_DIR/tour.mp4
python3 cartoon.py                                   # $VID_DIR/cartoon.mp4
python3 tour.py --still 6 4.5                        # one frame to look at: scene 6 at 4.5 s
python3 cartoon.py --still 25                        # the cartoon at 25 s

# the copies of the site: 1280×720, and a poster each
for n in tour cartoon; do
  ffmpeg -i "$VID_DIR/$n.mp4" -vf scale=1280:720 -c:v libx264 -crf 25 -preset veryfast \
    -pix_fmt yuv420p -movflags +faststart -an ../../docs/media/$n.mp4
done
```

Each scene is its own file, joined with `-c copy`: after a change, `python3 tour.py 6 7` renders
scene 6 again, and 7 because it fades in from 6. The positions of the cursor are fractions of the
screenshots: when a page of the panel moves, check them.
