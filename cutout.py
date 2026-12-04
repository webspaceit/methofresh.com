from PIL import Image
import numpy as np

img = Image.open(r"E:\wamp64\www\methofresh.com\media-output\img-mx8qpn9b-1184ffed.png").convert("RGBA")
data = np.array(img)

r = data[:,:,0].astype(int)
g = data[:,:,1].astype(int)
b = data[:,:,2].astype(int)

whiteness = np.minimum(np.minimum(r, g), b)
alpha_channel = np.clip((255 - whiteness) * 3, 0, 255).astype(np.uint8)
hard_white = (r >= 245) & (g >= 245) & (b >= 245)
alpha_channel[hard_white] = 0

data[:,:,3] = alpha_channel
result = Image.fromarray(data)
out_path = r"E:\wamp64\www\methofresh.com\media-output\trays-transparent.png"
result.save(out_path)

check = Image.open(out_path)
arr = np.array(check)
tp = int((arr[:,:,3] == 0).sum())
total = arr.shape[0] * arr.shape[1]
print("Size:", check.size)
print("Mode:", check.mode)
print("Transparent px:", tp, "/", total, str(round(tp*100/total,1)) + "%")
