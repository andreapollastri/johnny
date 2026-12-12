# The videos of the site

`docs/media/tour.mp4` and `docs/media/cartoon.mp4`, made with these scripts, and a tool to check the clips
of the site.

- **tour** — ninety seconds in the real panel, in chapters: a photo shared with a link, a key for an app, a
  client brought home from DigitalOcean, a website from a bucket, then the night `db-backups` is emptied
  with a stolen key and what Johnny kept, and who gets in. A camera, a cursor and captions over the
  screenshots of `docs/img` (`demo/screenshots.mjs`, which ends with `demo/attack.php`).
- **cartoon** — *The night a key was stolen*: server A is hacked at 02:14, its S3 key empties the backup
  bucket, the mirror says no, Johnny tells you, last night comes back. Drawn with cairo.
- **clipsheet** — every shot of `tools/docs-site/clips.php` drawn as the site's player frames it, with
  the cursor and the caption: look at it after changing a clip or retaking a screenshot.

They need Python 3 with `cairocffi`, `numpy`, `opencv-python` and Pillow, ffmpeg, and the fonts of the site
(Geist, Geist Mono, Caveat — `tools/docs-site/assets/fonts/`) installed for fontconfig. Everything goes to
`$VID_DIR` (default `/tmp/johnny-video`).

```bash
python3 tools/videos/tour.py                 # $VID_DIR/tour.mp4
python3 tools/videos/cartoon.py              # $VID_DIR/cartoon.mp4
python3 tools/videos/tour.py --still 12 3.5  # one frame to look at: scene 12 at 3.5 s
python3 tools/videos/cartoon.py --still 25   # the cartoon at 25 s
python3 tools/videos/clipsheet.py protect    # $VID_DIR/clip-protect.jpg

# the copies of the site: 1280×720, no sound, and a poster each
for n in tour cartoon; do
  ffmpeg -i "$VID_DIR/$n.mp4" -vf scale=1280:720 -c:v libx264 -crf 25 -preset veryfast \
    -pix_fmt yuv420p -movflags +faststart -an docs/media/$n.mp4
done
```

Each scene is its own file, joined with `-c copy`: after a change, `python3 tools/videos/tour.py 6 7`
renders scene 6 again, and 7 because it fades in from 6. No version numbers in the videos: they would
have to be made again at every release.
