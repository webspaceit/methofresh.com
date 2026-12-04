from PIL import Image

# Use the intermediate which has a black background
img = Image.open(r"E:\wamp64\www\methofresh.com\media-output\img-mx8qpn9b-1184ffed.png").convert("RGBA")
pixels = img.load()
w, h = img.size

for y in range(h):
    for x in range(w):
        r, g, b, a = pixels[x, y]
        # Darkness score: 0=pure black, 255=bright
        brightness = max(r, g, b)
        # Hard-zero very dark pixels (pure black background)
        if r <= 15 and g <= 15 and b <= 15:
            new_a = 0
        # Smooth transition for near-black
        elif brightness <= 40:
            new_a = int(brightness * 6)
            new_a = min(255, max(0, new_a))
        else:
            new_a = 255
        pixels[x, y] = (r, g, b, new_a)

out_path = r"E:\wamp64\www\methofresh.com\media-output\trays-transparent.png"
img.save(out_path)

check = Image.open(out_path)
cw, ch = check.size
cpx = check.load()
tp = sum(1 for y in range(ch) for x in range(cw) if cpx[x,y][3] == 0)
total = cw * ch
print("Size:", check.size)
print("Mode:", check.mode)
print("Transparent px:", tp, "/", total, str(round(tp*100/total, 1)) + "%")
