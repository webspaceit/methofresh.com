from PIL import Image

img = Image.open(r"E:\wamp64\www\methofresh.com\media-output\img-mx8qpn9b-1184ffed.png").convert("RGBA")
pixels = img.load()
w, h = img.size

for y in range(h):
    for x in range(w):
        r, g, b, a = pixels[x, y]
        whiteness = min(r, g, b)
        # Smooth alpha: 0 for pure white, 255 for clearly non-white
        new_a = min(255, max(0, (255 - whiteness) * 3))
        # Hard-zero truly white pixels
        if r >= 245 and g >= 245 and b >= 245:
            new_a = 0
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
