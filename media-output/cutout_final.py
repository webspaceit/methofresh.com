from PIL import Image

img = Image.open(r"E:\wamp64\www\methofresh.com\media-output\img-mx8qpn9b-1184ffed.png").convert("RGBA")
pixels = img.load()
w, h = img.size

# Background is ~253,253,253 (near-white). Trays have clear rims and red fill.
for y in range(h):
    for x in range(w):
        r, g, b, a = pixels[x, y]
        # Near-white background: all channels high AND low color saturation
        min_ch = min(r, g, b)
        max_ch = max(r, g, b)
        saturation = max_ch - min_ch  # low = grey/white, high = colored

        # Hard transparent: very near-white with low saturation
        if min_ch >= 240 and saturation <= 20:
            new_a = 0
        # Smooth transition zone
        elif min_ch >= 210 and saturation <= 30:
            # Fade based on how white/grey it is
            fade = (min_ch - 210) / 30.0
            new_a = int(255 * (1.0 - fade))
            new_a = max(0, min(255, new_a))
        else:
            new_a = 255

        pixels[x, y] = (r, g, b, new_a)

out_path = r"E:\wamp64\www\methofresh.com\media-output\trays-transparent.png"
img.save(out_path)

check = Image.open(out_path)
cw, ch = check.size
cpx = check.load()
tp = sum(1 for y in range(ch) for x in range(cw) if cpx[x,y][3] == 0)
semi = sum(1 for y in range(ch) for x in range(cw) if 0 < cpx[x,y][3] < 255)
total = cw * ch
print("Size:", check.size, "Mode:", check.mode)
print("Fully transparent px:", tp, "/", total, str(round(tp*100/total,1)) + "%")
print("Semi-transparent px:", semi, str(round(semi*100/total,1)) + "%")
