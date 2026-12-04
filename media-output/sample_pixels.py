from PIL import Image

img = Image.open(r"E:\wamp64\www\methofresh.com\media-output\img-mx8qpn9b-1184ffed.png").convert("RGBA")
pixels = img.load()
w, h = img.size

# Sample corners and edges where background should be
print("Corners:")
print("TL:", pixels[5, 5])
print("TR:", pixels[w-5, 5])
print("BL:", pixels[5, h-5])
print("BR:", pixels[w-5, h-5])

print("\nEdge midpoints:")
print("Top mid:", pixels[w//2, 5])
print("Left mid:", pixels[5, h//2])
print("Right mid:", pixels[w-5, h//2])
print("Bottom mid:", pixels[w//2, h-5])

# Sample some interior spots that should be background (between trays)
print("\nInterior bg samples:")
print("Center-ish gap:", pixels[w//2, h//10])
print("Left gap:", pixels[w//4, h//2])
