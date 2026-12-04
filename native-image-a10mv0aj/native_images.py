"""Accio native pixel operations. JSON via argv or --request-file; one JSON receipt on stdout.
Fixed resize/crop/split/rotate/flip/pad/convert/compress/stitch/grid operations.
JSON input and measured output files; all processing uses the Host Pillow runtime.
Never downloads models, installs packages, or runs a remote image generation API.
"""
from __future__ import annotations
import io
import json
import math
import sys
import tempfile
import traceback
import hashlib
import time
import shutil
import os
import re
import secrets
from urllib.error import HTTPError, URLError
from http.client import HTTPException
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.request import urlopen
from urllib.parse import urlparse, unquote

MAX_PIXELS = 64_000_000
MAX_INPUT_BYTES = 64 * 1024 * 1024
_deadline=None
_stage='validate'
_fetch_attempts=[]

def modal_dimension(values):
    counts={value:values.count(value) for value in set(values)}
    frequency=max(counts.values())
    if frequency==1:return median_dimension(values)
    return max(value for value,count in counts.items() if count==frequency)

def median_dimension(values):
    ordered=sorted(values);middle=len(ordered)//2
    if len(ordered)%2:return ordered[middle]
    return math.floor((ordered[middle-1]+ordered[middle])/2+0.5)

def remaining_seconds():
    return max(0.05,_deadline-time.monotonic()) if _deadline is not None else 10

def checkpoint(stage):
    if _deadline is not None and time.monotonic()>=_deadline:
        raise Blocked("NATIVE_RT_EXCEEDED","Native processing exceeded its available time budget.",stage=_stage,phase=stage,effectsUnknown=True,doNotRetry=True)

class Blocked(Exception):
    def __init__(self, code, message, **details):
        super().__init__(message)
        self.code, self.details = code, details

def need(ok, code, message, **details):
    if not ok:
        raise Blocked(code, message, **details)

def positive(value):
    return isinstance(value, int) and not isinstance(value, bool) and value > 0

def bounded(w, h):
    need(positive(w) and positive(h) and w * h <= MAX_PIXELS, "INPUT_INVALID", "Positive dimensions within the 64MP native limit are required.")
    return w, h

def normalized_transparency(im):
    # Palette and RGB color-key transparency may live in info, not an A band.
    return im.convert("RGBA") if "transparency" in im.info else im

def metadata(path, image=None):
    with Image.open(path) as stored:
        im = image if image is not None else normalized_transparency(ImageOps.exif_transpose(stored))
        alpha = im.getchannel("A").getextrema() if "A" in im.getbands() else None
        return {"path": str(Path(path).resolve()), "width": im.width, "height": im.height,
                "format": stored.format.lower(), "bytes": Path(path).stat().st_size,
                "hasAlpha": alpha is not None, "alphaExtrema": list(alpha) if alpha else None,
                "hasTransparency": bool(alpha and alpha[0] < 255)}

def load(path, resize_params=None):
    with Image.open(path) as original:
        need(getattr(original, "n_frames", 1) == 1, "OUT_OF_SCOPE", "Animated image inputs are not handled by this workflow.")
        raw_size=original.size
        orientation=original.getexif().get(274,1)
        oriented_size=raw_size[::-1] if orientation in (5,6,7,8) else raw_size
        target=None
        if raw_size[0]*raw_size[1]>MAX_PIXELS and resize_params is not None:
            resolved=resolve_resize(oriented_size,resize_params)
            target=(resolved['width'],resolved['height'])
            if target[0]<=oriented_size[0] and target[1]<=oriented_size[1]:
                draft_target=target[::-1] if orientation in (5,6,7,8) else target
                original.draft(original.mode,draft_target)
        decoded_size=original.size
        im = normalized_transparency(ImageOps.exif_transpose(original)).copy()
        im.info['nativeSourceDecode']={'originalSize':list(oriented_size),'decodedSize':list(decoded_size),
                                     'loadedSize':list(im.size),'decoderDownsampled':decoded_size!=raw_size}
        return im

def fetch(source, directory, index, attempts=3):
    parsed = urlparse(source)
    if parsed.scheme in ("http", "https"):
        target = directory / ("source-" + str(index) + ".image")
        need(positive(attempts) and attempts<=5,'INPUT_INVALID','source_download_attempts must be an integer from 1 to 5.')
        history=[]
        audit_path=directory/('source-'+str(index)+'.attempts.json')
        def persist():
            try:
                pending=audit_path.with_suffix('.json.tmp')
                pending.write_text(json.dumps({'sourceIndex':index,'source':source,'maxAttempts':attempts,'attempts':history}),encoding='utf-8')
                pending.replace(audit_path)
            except OSError as cause:raise Blocked('SOURCE_CACHE_WRITE_FAILED','Download attempt records could not be saved.') from cause
        for attempt in range(attempts):
            try:checkpoint('source_fetch')
            except Blocked as error:
                error.details.update(sourceIndex=index,source=source,attemptCount=len(history),maxAttempts=attempts,retriesExhausted=False,attempts=history,attemptsPath=str(audit_path))
                raise
            started=time.monotonic()
            timeout=min(10,max(.05,(remaining_seconds()-2-.25*sum(range(attempt+1,attempts)))/max(1,attempts-attempt)))
            record={'index':index,'source':source,'attempt':attempt+1,'maxAttempts':attempts,'path':str(target),'state':'started','timeoutSeconds':timeout}
            history.append(record);_fetch_attempts.append(record);persist()
            try:
                # Share the existing total deadline rather than granting each
                # retry a fresh processing budget. Leave room for backoff/work.
                with urlopen(source, timeout=timeout) as response:
                    record.update(httpStatus=getattr(response,'status',None),contentType=getattr(response,'headers',{}).get('Content-Type'))
                    data = response.read(MAX_INPUT_BYTES + 1)
                record['bytes']=len(data)
                need(len(data)<=MAX_INPUT_BYTES,'INPUT_TOO_LARGE','Source exceeds the native input byte limit.')
                try:target.write_bytes(data)
                except OSError as cause:raise Blocked('SOURCE_CACHE_WRITE_FAILED','The downloaded response could not be written to the workspace.') from cause
                prefix=data[:512].lstrip(b'\xef\xbb\xbf\r\n\t ').lower()
                need(not prefix.startswith((b'<!doctype html',b'<html',b'<head')),'SOURCE_RESPONSE_INVALID','The image URL returned an HTML page instead of image data.')
                try:
                    with Image.open(target) as probe:
                        need(getattr(probe,'n_frames',1)==1,'OUT_OF_SCOPE','Animated image inputs are not handled by this workflow.')
                        # Decode in load(), where the requested actions are known.
                        need(positive(probe.width) and positive(probe.height),'INPUT_INVALID','Positive source dimensions are required.')
                        record.update(imageFormat=probe.format,width=probe.width,height=probe.height)
                        probe.verify()
                except Blocked:raise
                except Exception as cause:
                    content_type=(record.get('contentType') or '').lower()
                    code='SOURCE_RESPONSE_INVALID' if content_type.startswith('text/') or 'json' in content_type else 'SOURCE_DECODE_FAILED'
                    raise Blocked(code,'The downloaded response could not be decoded as an image.') from cause
                record.update(state='completed',elapsedMs=round((time.monotonic()-started)*1000,3))
                persist()
                return str(target)
            except (OSError,URLError,HTTPException,Blocked) as cause:
                code=cause.code if isinstance(cause,Blocked) else 'SOURCE_FETCH_FAILED'
                if isinstance(cause,HTTPError):record['httpStatus']=cause.code
                record.update(state='failed',code=code,errorType=type(cause.__cause__ or cause).__name__,message=str(cause),elapsedMs=round((time.monotonic()-started)*1000,3))
                persist()
                retryable_code=code in ('SOURCE_FETCH_FAILED','SOURCE_RESPONSE_INVALID','SOURCE_DECODE_FAILED')
                if not retryable_code or attempt+1==attempts:
                    label=str(index+1) if isinstance(index,int) else str(index)
                    raise Blocked(code,'Source '+label+' failed after '+str(attempt+1)+' download attempt(s): '+str(cause),stage='source_fetch',sourceIndex=index,source=source,responsePath=str(target) if target.exists() else None,retryable=False,effectsState='no_output',attemptCount=attempt+1,maxAttempts=attempts,retriesExhausted=retryable_code and attempt+1==attempts,attempts=history,attemptsPath=str(audit_path)) from cause
                time.sleep(min(.25*(attempt+1),max(0,remaining_seconds()-.1)))
    source_path = Path(source).expanduser()
    need(source_path.is_absolute() and source_path.is_file(), "ASSET_BINDING_REQUIRED", "Native input must be a real readable local file or image URL.", source=source)
    need(source_path.stat().st_size<=MAX_INPUT_BYTES,'INPUT_TOO_LARGE','Source exceeds the native input byte limit.',source=source)
    return str(source_path.resolve())

def rgba_color(value):
    if value is None:
        return (0, 0, 0, 0)
    if isinstance(value, (list, tuple)) and len(value) in (3, 4) and all(isinstance(v, int) and 0 <= v <= 255 for v in value):
        return tuple(value) + ((255,) if len(value) == 3 else ())
    try:
        return ImageColor.getcolor(value, "RGBA")
    except (ValueError, TypeError) as cause:
        raise Blocked("INPUT_INVALID", "background must be a real color value.") from cause

def anchor_xy(canvas, child, anchor="center"):
    need(anchor in ("center","top","bottom","left","right","top-left","top-right","bottom-left","bottom-right"),
         "INPUT_INVALID", "Unsupported anchor.")
    dx, dy = canvas[0] - child[0], canvas[1] - child[1]
    return (0 if "left" in anchor else dx if "right" in anchor else dx // 2,
            0 if "top" in anchor else dy if "bottom" in anchor else dy // 2)

def resolve_crop_box(size, p):
    width, height = size
    need("scale" not in p, "INPUT_INVALID", "Crop does not resize pixels; scale is not a supported parameter.")
    if p.get('relative_rect') is not None:
        r=p['relative_rect']
        need(isinstance(r,dict) and all(isinstance(r.get(k),(int,float)) and not isinstance(r.get(k),bool) and math.isfinite(r[k]) for k in ('x','y','width','height')) and r['x']>=0 and r['y']>=0 and r['width']>0 and r['height']>0 and r['x']+r['width']<=1 and r['y']+r['height']<=1,'INPUT_INVALID','relative_rect must lie within normalized [0,1] coordinates.')
        left,top=math.floor(r['x']*width),math.floor(r['y']*height)
        right,bottom=math.floor((r['x']+r['width'])*width+1e-9),math.floor((r['y']+r['height'])*height+1e-9)
        return resolve_crop_box(size,{'rect':{'x':left,'y':top,'width':right-left,'height':bottom-top}})
    rect, anchored = p.get("rect"), p.get("anchor_crop")
    need(bool(rect) != bool(anchored), "NEEDS_INPUT", "Choose crop coordinates, a relative region, or an anchored size/ratio.")
    if rect:
        x, y, w, h = [rect.get(k) for k in ("x", "y", "width", "height")]
        need(all(isinstance(v, int) and not isinstance(v, bool) for v in (x,y,w,h)) and x >= 0 and y >= 0 and w > 0 and h > 0 and x+w <= width and y+h <= height,
             "INPUT_INVALID", "The crop rectangle must lie within the measured source.")
    else:
        need(isinstance(anchored,dict), 'INPUT_INVALID', 'anchor_crop must be an object.')
        fixed = 'width' in anchored or 'height' in anchored
        need(fixed != ('ratio' in anchored), 'INPUT_INVALID', 'Choose a crop ratio or fixed width/height, not both.')
        if fixed:
            w, h = anchored.get('width'), anchored.get('height')
            need(positive(w) and positive(h) and w <= width and h <= height,
                 'INPUT_INVALID', 'Fixed crop width/height must fit inside the measured source; no scaling is allowed.')
            x, y = anchor_xy(size, (w,h), anchored.get('anchor','center'))
            return resolve_crop_box(size, {'rect': {'x':x, 'y':y, 'width':w, 'height':h}})
        try:
            rw, rh = [int(v) for v in anchored["ratio"].split(":")]
            need(rw > 0 and rh > 0, "INPUT_INVALID", "Crop ratio must be positive.")
        except (ValueError, KeyError, AttributeError) as cause:
            raise Blocked("INPUT_INVALID", "Invalid explicit crop ratio.") from cause
        ratio = rw / rh
        w, h = (width, max(1, round(width/ratio))) if width/height < ratio else (max(1, round(height*ratio)), height)
        x, y = anchor_xy(size, (w,h), anchored.get("anchor","center"))
    return x, y, x+w, y+h

def crop(im, p):
    return im.crop(resolve_crop_box(im.size, p))

def encoded(im, fmt, p, quality=None):
    fmt = fmt.lower()
    if fmt == "jpg":
        fmt = "jpeg"
    need(fmt in ("png","jpeg","webp"), "INPUT_INVALID", "Supported native output formats: png, jpeg, webp.")
    Image.init()
    need(fmt.upper() in Image.SAVE,"CAPABILITY_REQUIRED","The active Pillow runtime has no encoder for the requested format.",requiredFormat=fmt)
    output = normalized_transparency(im)
    if fmt == 'png' and output.mode in ('CMYK', 'YCbCr', 'HSV'):
        output = output.convert('RGB')
    if fmt == 'png':
        need(output.mode in ('1','L','LA','P','RGB','RGBA','I','I;16','I;16L','I;16B'),
             'INPUT_INVALID', 'The source pixel mode cannot be encoded as PNG without an explicit pixel conversion.',
             sourceMode=output.mode,requestedFormat=fmt)
    if fmt == "png" and output.mode == "I":
        low, high = output.getextrema()
        need(0 <= low <= high <= 65535, "PNG_INTEGER_RANGE_UNSUPPORTED",
             "PNG cannot preserve integer samples outside 0–65535; no clipping or rescaling was applied.",
             mode=output.mode, minimum=low, maximum=high)
        output = output.convert("I;16")
    if fmt == "jpeg":
        need(not p.get('lossless',False),'INPUT_INVALID','JPEG does not support lossless=true.')
        if "A" in output.getbands() and output.getchannel("A").getextrema()[0] < 255:
            need(p.get("background") is not None, "NEEDS_INPUT", "JPEG cannot retain alpha. Choose an opaque background or a transparent output format.",
                 questions=[{'field':'background','message':'Choose an opaque background for JPEG, or select PNG/WebP to retain transparency.' if p.get('ui_locale','en')=='en' else 'Choose an opaque background for JPEG, or select PNG/WebP to retain transparency.'}])
            color = rgba_color(p["background"])
            need(color[3] == 255, "INPUT_INVALID", "JPEG background must be opaque.")
            opaque = Image.new("RGBA", output.size, color)
            opaque.alpha_composite(output.convert("RGBA"))
            output = opaque
        output = output.convert("RGB")
    buffer = io.BytesIO()
    options = {"optimize": p.get("target_bytes") is not None}
    if fmt=="png": options["compress_level"]=9 if p.get("target_bytes") is not None else 3
    if fmt=="webp": options["method"]=4
    if fmt=='webp': options.update(lossless=p.get('lossless',False),exact=True)
    if fmt=='jpeg':
        options['progressive']=p.get('progressive',False)
        if 'subsampling' in p:options['subsampling']=p['subsampling']
    if fmt in ("jpeg","webp"):
        options["quality"] = quality if quality is not None else p.get("quality", 92)
        need(isinstance(options["quality"],int) and 1 <= options["quality"] <= 100, "INPUT_INVALID", "quality must be 1–100.")
    output.save(buffer, format=fmt.upper(), **options)
    return buffer.getvalue(), fmt

def source_stem(source):
    parsed=urlparse(source)
    path=unquote(parsed.path) if parsed.scheme in ('http','https') else source
    name=path.replace('\\','/').rsplit('/',1)[-1]
    stem=Path(name).stem
    stem=re.sub(r'[<>:"/\\|?*\x00-\x1f\x7f]', '_',stem).strip(' .')
    return stem.encode('utf-8')[:160].decode('utf-8',errors='ignore') or 'image'

def result_filename(stem,index,count,fmt):
    return 'output-'+str(index)+'.'+('jpg' if fmt=='jpeg' else fmt)

def result_count(actions,count):
    for action in actions:
        p=action.get('params',{})
        if action['op']=='split':count=len(p['rects']) if p.get('rects') else p['rows']*p['cols']
        elif action['op'] in ('stitch','grid'):count=1
    return count

def resolve_output(output,workspace):
    output={} if output is None else output
    need(isinstance(output,dict) and set(output)<= {'directory','filename','manifest_path','manifest'},'INPUT_INVALID','Invalid output fields.')
    need('manifest' not in output or type(output['manifest']) is bool,'INPUT_INVALID','output.manifest must be boolean.')
    need(not (output.get('manifest') is False and 'manifest_path' in output),'INPUT_INVALID','manifest=false conflicts with manifest_path.')
    resolved={k:v for k,v in output.items() if k!='manifest'}
    if 'directory' not in resolved:
        base=workspace_target(str(workspace/'media-output'),workspace)
        base.mkdir(parents=True,exist_ok=True)
        for _ in range(64):
            directory=base/f'{secrets.randbelow(10**16):016d}'
            try:directory.mkdir();break
            except FileExistsError:continue
        else:raise Blocked('OUTPUT_DIRECTORY_UNAVAILABLE','Could not allocate a unique task directory.')
        resolved['directory']=str(directory)
    if output.get('manifest') is True and 'manifest_path' not in resolved:
        resolved['manifest_path']=str(Path(resolved['directory'])/'outputs.json')
    return resolved

def save(im, p, directory, index, name_stem=None, result_count=1):
    bounded(*im.size)
    original_size=im.size
    fmt = p.get("format", "png").lower()
    target = p.get("target_bytes")
    trials=[]
    selected_quality=p.get('quality',92) if fmt in ('jpeg','webp') else None
    selected_progressive=p.get('progressive',False) if fmt=='jpeg' else None
    lossless=fmt=='png' or (fmt=='webp' and p.get('lossless',False))
    if target is not None:
        need(positive(target), "INPUT_INVALID", "target_bytes must be a positive integer.")
        need(fmt in ("png","jpeg","webp"), "INPUT_INVALID", "Byte compression supports png, jpeg or webp.")
        allow_resize=p.get('allow_resize',True)
        min_dimension=p.get('min_dimension',128)
        max_resizes=p.get('max_resize_attempts',12)
        need(isinstance(allow_resize,bool) and positive(min_dimension) and positive(max_resizes) and max_resizes<=20,
             'INPUT_INVALID','Require boolean allow_resize, positive min_dimension and 1–20 max_resize_attempts.')
        if not lossless:
            minimum=p.get('min_quality',75);maximum=p.get('quality',95)
            need(positive(minimum) and positive(maximum) and minimum<=maximum<=100,'INPUT_INVALID','Require 1 <= min_quality <= quality <= 100.')
        # Keep the original for the first encoding. Prepare a filterable source
        # only for fallback: Pillow forces nearest-neighbour for P/1, and
        # signed I Lanczos interpolation can overshoot PNG's sample range.
        source=im
        if im.mode in ('P','1'):
            source=normalized_transparency(im).convert('RGBA' if 'transparency' in im.info else 'RGB' if im.mode=='P' else 'L')
        elif fmt=='png' and im.mode=='I' and 0<=im.getextrema()[0]<=im.getextrema()[1]<=65535:
            source=im.convert('I;16')
        for resize_index in range(max_resizes+1):
            checkpoint('compression')
            chosen=None
            modes=[None] if lossless else [p.get('progressive',False)] if 'progressive' in p or fmt!='jpeg' else [False,True]
            size_trials=[]
            for progressive in modes:
                def trial(q):
                    checkpoint('compression')
                    value,_=encoded(im,fmt,{**p,'progressive':progressive},q)
                    record={'quality':q,'bytes':len(value),'progressive':progressive if fmt=='jpeg' else None,'width':im.width,'height':im.height}
                    trials.append(record);size_trials.append(record)
                    return value
                value=trial(None if lossless else minimum)
                if len(value)>target:continue
                if lossless:
                    chosen=(value,None,None)
                    break
                candidate=(value,minimum,progressive)
                lo,hi=minimum+1,maximum
                while lo<=hi:
                    q=(lo+hi)//2;value=trial(q)
                    if len(value)<=target:candidate=(value,q,progressive);lo=q+1
                    else:hi=q-1
                if chosen is None or candidate[1]>chosen[1] or (candidate[1]==chosen[1] and len(candidate[0])<len(chosen[0])):chosen=candidate
            if chosen is not None:
                data,selected_quality,selected_progressive=chosen
                break
            floor_scale=min(1,min_dimension/min(original_size))
            current_scale=min(im.width/original_size[0],im.height/original_size[1])
            if not allow_resize or resize_index==max_resizes or current_scale<=floor_scale:break
            ratio=min(0.95,math.sqrt(target/min(t['bytes'] for t in size_trials))*0.95)
            scale=max(floor_scale,current_scale*ratio)
            size=tuple(max(1,round(side*scale)) for side in original_size)
            if size==im.size:break
            # Always sample the pre-compression image, never an encoded/resized candidate.
            im=source.resize(size,Image.Resampling.LANCZOS)
        need(chosen is not None,'TARGET_BYTES_UNREACHABLE','Tested encodings and permitted proportional resizing cannot meet the byte limit.',stage='encode',targetBytes=target,minQuality=None if lossless else minimum,maximumQuality=None if lossless else maximum,minimumAttemptedBytes=min(t['bytes'] for t in trials),attempts=trials,allowResize=allow_resize,minDimension=min_dimension,maxResizeAttempts=max_resizes,retryable=False,effectsState='no_output')
    else:
        data, fmt = encoded(im, fmt, p)
    target_path = directory / result_filename(name_stem,index,result_count,fmt)
    target_path.write_bytes(data)
    info = metadata(target_path)
    with Image.open(target_path) as saved:
        decoded=normalized_transparency(saved)
        verification_mode='I' if fmt=='png' and im.mode in ('I','I;16','I;16L','I;16B') else 'RGBA'
        exact=decoded.convert(verification_mode).tobytes()==im.convert(verification_mode).tobytes() and decoded.size==im.size
    if lossless:need(exact,'FILE_VERIFICATION_FAILED','Lossless output pixels differ from the processed image.')
    info['encoding']={'lossy':not lossless,'quality':selected_quality if not lossless else None,'progressive':selected_progressive if fmt=='jpeg' else None,'lossless':lossless,'reencoded':True,'decodedPixelsPreserved':exact,'trials':trials}
    if target is not None:
        info['encoding'].update(resized=im.size!=original_size,originalSize=list(original_size),outputSize=list(im.size))
        if im.size!=original_size:info['encoding']['decodedPixelsPreserved']=False
    if target is not None:
        need(info["bytes"] <= target, "FILE_VERIFICATION_FAILED", "The saved file exceeds target_bytes.")
    return info

def blank_check(image, rectangles, background):
    from PIL import ImageChops, ImageDraw
    mask=Image.new('L',image.size,255)
    draw=ImageDraw.Draw(mask)
    for x,y,w,h in rectangles:draw.rectangle((x,y,x+w-1,y+h-1),fill=0)
    blank=mask.histogram()[255]
    difference=ImageChops.difference(image.convert('RGBA'),Image.new('RGBA',image.size,background))
    for band in difference.split():
        need(ImageChops.multiply(band,mask).getbbox() is None,'FILE_VERIFICATION_FAILED','Gap, padding or empty-cell color differs from the bound RGBA color.')
    return {'backgroundRGBA':list(background),'blankPixels':blank,'backgroundVerified':True,'verificationStage':'before_encoding'}


def resolve_resize(size, p, ui_locale='zh'):
    width, height = size
    english=ui_locale=='en'
    w,h=p.get('width'),p.get('height')
    need(w is not None or h is not None, 'NEEDS_INPUT', 'Specify resize width or height.',
         questions=[{'field':'resize_size','message':'Specify target width or height in pixels.' if english else 'Specify target width or height in pixels.'}])
    need((w is None or positive(w)) and (h is None or positive(h)), 'INPUT_INVALID', 'Resize dimensions must be positive integers.')
    mode=p.get('mode','proportional')
    need(mode in ('proportional','stretch'), 'INPUT_INVALID', 'Resize mode must be proportional or stretch.')
    need(isinstance(p.get('allow_upscale',True),bool), 'INPUT_INVALID', 'allow_upscale must be boolean.')
    need(mode!='stretch' or (w is not None and h is not None), 'INPUT_INVALID', 'Stretch requires both dimensions.')
    if w is None:w=max(1,math.floor(h*width/height+0.5))
    elif h is None:h=max(1,math.floor(w*height/width+0.5))
    elif mode=='proportional':
        need(h==max(1,math.floor(w*height/width+0.5)) or w==max(1,math.floor(h*width/height+0.5)),
             'NEEDS_INPUT', 'Target dimensions conflict with source proportions; confirm stretch or revise dimensions. Crop/pad require separately authorized actions.',
             questions=[{'field':'resize_mode','message':'Target dimensions conflict with the source proportions. Confirm stretching or revise the dimensions; explicitly request cropping or padding if needed.' if english else 'Target dimensions conflict with the source proportions. Confirm stretching or revise the dimensions; explicitly request cropping or padding if needed.'}])
    bounded(w,h)
    need(p.get('allow_upscale',True) or (w<=width and h<=height), 'INPUT_INVALID', 'Resize would upscale despite allow_upscale=false.')
    resample=p.get('resample','lanczos')
    need(resample in ('nearest','bilinear','bicubic','lanczos'),'INPUT_INVALID','Unsupported resize resampling filter.')
    return {'width':w,'height':h,'mode':mode,'resample':resample,'allow_upscale':p.get('allow_upscale',True)}

def resolve_split_rects(size, p):
    width, height = size
    rects = p.get("rects")
    need(not (rects and ("rows" in p or "cols" in p)), "INPUT_INVALID", "Choose split rectangles or rows/cols.")
    if rects is None:
        rows, cols = p.get("rows"), p.get("cols")
        need(positive(rows) and positive(cols) and 2 <= rows*cols <= 12 and rows <= height and cols <= width,
             "INPUT_INVALID", "split requires 2–12 nonempty cells.")
        rects = [{"x":c*width//cols, "y":r*height//rows,
                  "width":(c+1)*width//cols-c*width//cols,
                  "height":(r+1)*height//rows-r*height//rows} for r in range(rows) for c in range(cols)]
    need(isinstance(rects,list) and 2 <= len(rects) <= 12, "INPUT_INVALID", "split requires 2–12 rectangles.")
    return rects

def resolve_padding(size, p):
    width, height = size
    margins, canvas = p.get("margins"), p.get("canvas")
    need(not("margins" in p and "canvas" in p),"INPUT_INVALID","Choose margins or target canvas, not both.")
    if "margins" in p:
        need(isinstance(margins,dict) and all(isinstance(margins.get(k),int) and not isinstance(margins.get(k),bool) and margins[k]>=0 for k in ("left","top","right","bottom")),"INPUT_INVALID","Padding margins require nonnegative integer left/top/right/bottom values.")
    if "canvas" in p:
        need(isinstance(canvas,dict) and positive(canvas.get("width")) and positive(canvas.get("height")),"INPUT_INVALID","Padding canvas requires positive integer width/height.")
    default_margins="margins" not in p and "canvas" not in p
    if default_margins:
        ratio=p.get("padding_ratio",0.05)
        need(isinstance(ratio,(int,float)) and not isinstance(ratio,bool) and math.isfinite(ratio) and 0<ratio<=1,"INPUT_INVALID","padding_ratio must be greater than zero and at most one per side.")
        edge=max(1,round(min((width,height))*ratio))
        margins={k:edge for k in ("left","top","right","bottom")}
    if margins:
        m = [margins.get(k) for k in ("left","top","right","bottom")]
        need(all(isinstance(v,int) and not isinstance(v,bool) and v >= 0 for v in m), "INPUT_INVALID", "Padding margins must be nonnegative integers.")
        size = bounded(width+m[0]+m[2], height+m[1]+m[3])
        xy = (m[0],m[1])
    else:
        size = bounded(canvas["width"],canvas["height"])
        need(size[0] >= width and size[1] >= height, "INPUT_INVALID", "Padding must not crop the existing image.")
        xy = anchor_xy(size, (width,height), canvas.get("anchor","center"))
    return margins, size, xy, default_margins

def preflight_chain(sizes, actions, ui_locale='zh'):
    """Propagate exact known dimensions without allocating or modifying pixels."""
    sizes = list(sizes)
    checks = []
    for index, action in enumerate(actions):
        checkpoint("preflight")
        op, p = action["op"], action.get("params", {})
        before = list(sizes)
        try:
            need(op in ('resize','crop','split','rotate','flip','pad','convert','compress','stitch','grid'),
                 'OUT_OF_SCOPE', 'Choose a supported image operation.')
            need(op in ('stitch','grid') or len(sizes)==1, 'INPUT_INVALID', op+' takes exactly one current image.')
            need(op!='stitch' or len(sizes)>=2, 'INPUT_INVALID', 'stitch requires at least two current images.')
            need(op!='compress' or index==len(actions)-1, 'INPUT_INVALID', 'Byte compression must be the final native step.')
            if p.get('order') is not None:
                order=p['order']
                need(isinstance(order,list) and len(order)==len(sizes) and all(type(i) is int for i in order) and set(order)==set(range(len(sizes))),
                     'INPUT_INVALID', 'order must select each actual source exactly once.')
                sizes=[sizes[i] for i in order]
            size=sizes[0]
            if op=='resize' and size is not None:
                resolved=resolve_resize(size,p,ui_locale)
                sizes=[(resolved['width'],resolved['height'])]
            elif op=='crop' and size is not None:
                x,y,right,bottom=resolve_crop_box(size,p)
                sizes=[bounded(right-x,bottom-y)]
            elif op=='split':
                if size is not None:
                    boxes=[resolve_crop_box(size,{'rect':r}) for r in resolve_split_rects(size,p)]
                    sizes=[bounded(right-x,bottom-y) for x,y,right,bottom in boxes]
                else:
                    sizes=[None]*result_count([action],len(sizes))
            elif op=='pad' and size is not None:
                sizes=[resolve_padding(size,p)[1]]
            elif op=='rotate' and size is not None:
                angle=p.get('angle')
                need(isinstance(angle,(int,float)) and not isinstance(angle,bool) and math.isfinite(angle),
                     'NEEDS_INPUT', 'A numeric clockwise rotation angle is required.')
                if p.get('expand',True):
                    sizes=[size[::-1] if angle%360 in (90,270) else size if angle%360 in (0,180) else None]
            elif op in ('stitch','grid'):
                # Layout dimensions remain owned by the existing layout implementation.
                # Unknown is not an estimate: later size-dependent checks stay at runtime.
                sizes=[None]
            checks.append({'actionIndex':index,'op':op,'inputSizes':before,'outputSizes':list(sizes),
                           'dimensionsKnown':all(size is not None for size in sizes)})
        except Blocked as error:
            error.details.update(preflight=True,actionIndex=index,inputSizes=before)
            raise
    return checks

def apply(images, action, context):
    op, p = action["op"], action.get("params", {})
    if op not in ("stitch","grid"):
        need(len(images) == 1, "INPUT_INVALID", op + " takes exactly one current image.")
    if p.get("order") is not None:
        order=p["order"]
        need(isinstance(order,list) and len(order)==len(images) and set(order)==set(range(len(images))),"INPUT_INVALID","order must select each actual source exactly once.")
        images=[images[i] for i in order]
    im = images[0]
    if op == "resize":
        decode=im.info.get('nativeSourceDecode',{}) if not context.get('checks') else {}
        source_size=decode.get('originalSize',list(im.size))
        effective=resolve_resize(source_size,p,context.get('ui_locale','zh'))
        w,h=effective['width'],effective['height']
        filters={'nearest':Image.Resampling.NEAREST,'bilinear':Image.Resampling.BILINEAR,'bicubic':Image.Resampling.BICUBIC,'lanczos':Image.Resampling.LANCZOS}
        resample=effective['resample']
        source=normalized_transparency(im)
        if source.mode=='P' or source.mode=='1':source=source.convert('RGBA' if 'transparency' in im.info else 'RGB')
        result=source.copy() if source.size==(w,h) else source.resize((w,h),filters[resample])
        effective={**p,**effective}
        context['checks'].append({'op':'resize','effective_params':effective,'sourceSize':source_size,'outputSize':[w,h],
                                  'scale':[w/source_size[0],h/source_size[1]],'resampled':tuple(source_size)!=(w,h),
                                  'decoderDownsampled':decode.get('decoderDownsampled',False),'verificationStage':'before_encoding'})
        return [result]
    if op == "crop":
        box=resolve_crop_box(im.size,p)
        result=im.crop(box)
        x,y=box[:2]
        effective={k:v for k,v in p.items() if k not in ('relative_rect','anchor_crop','rect')}
        effective['rect']={'x':x,'y':y,'width':result.width,'height':result.height}
        context['checks'].append({'op':'crop','effective_params':effective,'sourceSize':list(im.size),'outputSize':list(result.size),'rounding':'floor_start_and_end'})
        return [result]
    if op == "split":
        rects = resolve_split_rects(im.size,p)
        results=[crop(im, {"rect":rect}) for rect in rects]
        context['checks'].append({'op':'split','effective_params':{**{k:v for k,v in p.items() if k not in ('rows','cols','rects')},'rects':rects},'sourceSize':list(im.size),'outputSizes':[list(i.size) for i in results],'verificationStage':'before_encoding'})
        return results
    if op == "rotate":
        if 'background' not in p and context.get('output_format') == 'jpeg':
            p={**p,'background':'#FFFFFF'}
        angle = p.get("angle")
        need(isinstance(angle,(int,float)) and not isinstance(angle,bool) and math.isfinite(angle), "NEEDS_INPUT", "A numeric clockwise rotation angle is required.")
        result=im.convert("RGBA").rotate(-angle, Image.Resampling.BICUBIC, expand=p.get("expand",True), fillcolor=rgba_color(p.get("background")))
        verified=None
        transposes={0:None,90:Image.Transpose.ROTATE_270,180:Image.Transpose.ROTATE_180,270:Image.Transpose.ROTATE_90}
        if p.get('expand',True) and angle%360 in transposes:
            transpose=transposes[angle%360];expected=im.convert('RGBA') if transpose is None else im.convert('RGBA').transpose(transpose)
            verified=result.size==expected.size and result.tobytes()==expected.tobytes()
            need(verified,'FILE_VERIFICATION_FAILED','Right-angle rotation pixels do not match the specified direction.')
        context['checks'].append({'op':'rotate','effective_params':{**p,'expand':p.get('expand',True),'background':list(rgba_color(p.get('background')))},'pixelVerified':verified,'sourceSize':list(im.size),'outputSize':list(result.size),'verificationStage':'before_encoding'})
        return [result]
    if op == "flip":
        need(p.get("direction") in ("horizontal","vertical"), "NEEDS_INPUT", "Choose horizontal or vertical flip.")
        return [ImageOps.mirror(im) if p["direction"] == "horizontal" else ImageOps.flip(im)]
    if op == "pad":
        margins,size,xy,default_margins = resolve_padding(im.size,p)
        color=p.get("background","#FFFFFF")
        result = Image.new("RGBA",size,rgba_color(color))
        result.alpha_composite(im.convert("RGBA"),xy)
        effective={**p,'background':list(rgba_color(color))}
        if margins:effective={**{k:v for k,v in effective.items() if k not in ('canvas','padding_ratio')},'margins':margins}
        context["checks"].append({"op":"pad","effective_params":effective,"margins":margins,"canvas":list(size),"position":list(xy),"background":color,"default_margins":default_margins,"default_background":"background" not in p,**blank_check(result,[(xy[0],xy[1],im.width,im.height)],rgba_color(color))})
        return [result]
    if op in ("convert","compress"):
        return [im]
    if op in ("stitch","grid"):
        gap = p.get("gap",0)
        need(isinstance(gap,int) and not isinstance(gap,bool) and gap >= 0, "INPUT_INVALID", "gap must be a nonnegative integer.")
        original_sizes=[list(i.size) for i in images]
        boxes=[];layout=[]
        color=rgba_color(p.get('background','#FFFFFF'))
        if op == "stitch":
            direction = p.get("direction")
            need(direction in ("horizontal","vertical"), "NEEDS_INPUT", "Specify stitching direction.")
            horizontal = direction == "horizontal"
            mode=p.get('layout','uniform')
            need(mode in ('uniform','original'),'INPUT_INVALID','stitch layout must be uniform or original.')
            if mode=='uniform':
                cross=p.get('cross_size',modal_dimension([i.height if horizontal else i.width for i in images]))
                need(positive(cross),'INPUT_INVALID','cross_size must be positive.')
                resized=[]
                for image in images:
                    scale=cross/(image.height if horizontal else image.width)
                    need(scale<=1 or p.get('allow_upscale',True),'INPUT_CONFLICT','cross_size requires enlargement; explicitly disable allow_upscale only when a smaller cross_size is acceptable.')
                    target=bounded(max(1,round(image.width*scale)),cross) if horizontal else bounded(cross,max(1,round(image.height*scale)))
                    resized.append(image.resize(target,Image.Resampling.LANCZOS) if target!=image.size else image)
                images=resized
            size = bounded(sum(i.width for i in images)+gap*(len(images)-1) if horizontal else max(i.width for i in images),
                           max(i.height for i in images) if horizontal else sum(i.height for i in images)+gap*(len(images)-1))
            need(p.get('background','#FFFFFF') is not None or (horizontal and all(i.height==size[1] for i in images)) or (not horizontal and all(i.width==size[0] for i in images)),'INPUT_INVALID','A background is required when original-size stitching creates blank areas.')
            result = Image.new("RGBA",size,color)
            offset=0
            for index,image in enumerate(images):
                xy=(offset,(size[1]-image.height)//2) if horizontal else ((size[0]-image.width)//2,offset)
                result.alpha_composite(image.convert("RGBA"),xy)
                boxes.append((xy[0],xy[1],image.width,image.height))
                layout.append({'sourceIndex':p.get('order',list(range(len(images))))[index],'position':list(xy),'sourceSize':original_sizes[index],'renderedSize':list(image.size),'scale':[image.width/original_sizes[index][0],image.height/original_sizes[index][1]],'cropped':False})
                offset += (image.width if horizontal else image.height)+gap
        else:
            rows, cols = p.get("rows"), p.get("cols")
            need(positive(rows) and positive(cols) and rows*cols >= len(images), "NEEDS_INPUT", "Grid rows and cols must cover all sources.")
            mode=p.get('fit','cover')
            need(mode in ('contain','cover'),'INPUT_INVALID','grid fit must be contain or cover.')
            dimensions=[i.size for i in images]
            counts={size:dimensions.count(size) for size in set(dimensions)}
            top=max(counts.values());modal_sizes=[size for size,count in counts.items() if count==top]
            if top==1:
                default_cw=median_dimension([size[0] for size in dimensions]);default_ch=median_dimension([size[1] for size in dimensions])
            else:
                default_cw,default_ch=max(modal_sizes,key=lambda size:(size[0]*size[1],size[0],size[1]))
            cw,ch = p.get("cell_width",default_cw),p.get("cell_height",default_ch)
            bounded(cw,ch)
            result = Image.new("RGBA",bounded(cols*cw+gap*(cols-1),rows*ch+gap*(rows-1)),color)
            placements=p.get("placements",[{"source_index":i,"row":i//cols,"col":i%cols} for i in range(len(images))])
            need(isinstance(placements,list) and len(placements)==len(images) and all(isinstance(item,dict) and all(isinstance(item.get(k),int) and not isinstance(item.get(k),bool) for k in ("source_index","row","col")) for item in placements) and {item["source_index"] for item in placements}==set(range(len(images))) and len({(item["row"],item["col"]) for item in placements})==len(images),
                 "INPUT_INVALID", "Each source and grid cell must be assigned exactly once.")
            for item in placements:
                row,col=item["row"],item["col"]
                need(isinstance(row,int) and isinstance(col,int) and 0 <= row < rows and 0 <= col < cols, "INPUT_INVALID", "Grid coordinates are outside the canvas.")
                original=images[item['source_index']]
                scale=(max if mode=='cover' else min)(cw/original.width,ch/original.height)
                if mode=='contain' and not p.get('allow_upscale',False):scale=min(1,scale)
                need(scale<=1 or p.get('allow_upscale',mode=='cover'),'INPUT_CONFLICT','Grid fit requires enlargement; explicitly disable allow_upscale only when a smaller layout is acceptable.')
                scaled=bounded(max(cw if mode=='cover' else 1,round(original.width*scale)),max(ch if mode=='cover' else 1,round(original.height*scale)))
                image=original.resize(scaled,Image.Resampling.LANCZOS).convert('RGBA') if scaled!=original.size else original.convert('RGBA')
                crop_box=None
                if mode=='cover':
                    ox,oy=anchor_xy(image.size,(cw,ch));crop_box=[ox,oy,ox+cw,oy+ch];image=image.crop(crop_box)
                dx,dy=anchor_xy((cw,ch),image.size)
                xy=(col*(cw+gap)+dx,row*(ch+gap)+dy)
                need(p.get('background','#FFFFFF') is not None or image.size==(cw,ch),'INPUT_INVALID','A background is required for contain padding.')
                result.alpha_composite(image,xy)
                boxes.append((xy[0],xy[1],image.width,image.height))
                layout.append({'sourceIndex':p.get('order',list(range(len(images))))[item['source_index']],'cell':[row,col],'position':list(xy),'sourceSize':list(original.size),'scaledSize':list(scaled),'renderedSize':list(image.size),'scale':[scaled[0]/original.width,scaled[1]/original.height],'cropped':mode=='cover','cropBox':crop_box})
        effective={**p,'background':list(color),'gap':gap,'allow_upscale':p.get('allow_upscale',mode=='cover' if op=='grid' else True),'order':p.get('order',list(range(len(images))))}
        if op=='stitch':
            effective['layout']=mode
            if mode=='uniform':effective['cross_size']=cross
        else:effective.update(fit=mode,cell_width=cw,cell_height=ch,placements=placements)
        context['checks'].append({'op':op,'effective_params':effective,'layoutMode':mode,'canvas':list(result.size),'cellSize':[cw,ch] if op=='grid' else None,'gap':gap,'placements':layout,**blank_check(result,boxes,color)})
        return [result]
    raise Blocked("OUT_OF_SCOPE", "Operation is outside the current native catalog.", op=op)

def workspace_target(value, workspace, allow_root=False):
    need(isinstance(value,str) and bool(value.strip()),'INPUT_INVALID','Output paths must be nonempty strings.')
    target=Path(value)
    need(target.is_absolute(),'INPUT_INVALID','Output paths must be absolute.')
    root=workspace.resolve()
    resolved=target.resolve()
    need((allow_root and resolved==root) or root in resolved.parents,'INPUT_INVALID','Output paths must stay inside the canonical workspace.')
    return target.parent.resolve()/target.name

def validate_directory_path(directory):
    # Missing directories are allowed, but their first existing ancestor must
    # actually be a directory. A dangling link is not a creatable directory.
    ancestor=directory
    while not ancestor.exists() and not ancestor.is_symlink():
        ancestor=ancestor.parent
    need(ancestor.is_dir(),'INPUT_INVALID','Output directory or its existing ancestor is not a directory.',path=str(ancestor))

def validate_output(output, workspace, actions, source_count):
    if output is None:return
    need(isinstance(output,dict) and set(output)<= {'directory','filename','manifest_path'} and 'directory' in output,
         'INPUT_INVALID','output requires directory and only accepts directory, filename and manifest_path.')
    directory=workspace_target(output['directory'],workspace,allow_root=True)
    validate_directory_path(directory)
    if 'filename' in output:
        name=output['filename']
        need(isinstance(name,str) and bool(name.strip()) and name not in ('.','..') and '/' not in name and '\\' not in name and '\0' not in name,
             'INPUT_INVALID','output.filename must be a nonempty file basename.')
        count=source_count
        for action in actions:
            p=action.get('params',{})
            if action.get('op')=='split':count=len(p['rects']) if p.get('rects') else p.get('rows',0)*p.get('cols',0)
            elif action.get('op') in ('stitch','grid'):count=1
        need(count==1,'INPUT_INVALID','output.filename is only supported for one final result.')
    if 'manifest_path' in output:
        manifest=workspace_target(output['manifest_path'],workspace)
        need(manifest.suffix.lower()=='.json','INPUT_INVALID','The output manifest must use a .json filename.')
        validate_directory_path(manifest.parent)

def publish_atomic(target, writer):
    target.parent.mkdir(parents=True,exist_ok=True)
    fd,name=tempfile.mkstemp(prefix='.'+target.name+'.',suffix='.tmp',dir=target.parent)
    temporary=Path(name)
    try:
        with os.fdopen(fd,'wb') as stream:
            writer(stream)
            stream.flush()
            os.fsync(stream.fileno())
        # Complete bytes are published exclusively, never replacing an existing file.
        checkpoint('publish_name')
        os.link(temporary,target)
    except Blocked as error:
        error.details.update(targetPath=str(target),temporaryPath=str(temporary))
        raise
    except Exception as cause:
        code='OUTPUT_EXISTS' if isinstance(cause,FileExistsError) else 'OUTPUT_WRITE_FAILED'
        message='The specified output path already exists; existing bytes and the temporary file were preserved.' if code=='OUTPUT_EXISTS' else 'The final file could not be atomically published; the temporary file was preserved.'
        raise Blocked(code,message,
                      targetPath=str(target),temporaryPath=str(temporary),cause=str(cause),stage='deliver') from cause
    try:temporary.unlink()
    except OSError:pass
    return target

def file_digest(path):
    digest=hashlib.sha256()
    with path.open('rb') as stream:
        for chunk in iter(lambda:stream.read(1024*1024),b''):digest.update(chunk)
    return digest.hexdigest()

def deliver_output(output, files, comparisons, workspace, source_paths, start=0):
    if output is None:return files,comparisons,None
    global _stage
    _stage='deliver'
    published=[]
    try:
        directory=workspace_target(output['directory'],workspace,allow_root=True)
        sources={Path(path).resolve() for path in source_paths}
        allocated=[Path(output['filename']).stem if 'filename' in output else 'output-'+str(start+i) for i in range(len(files))]
        plan=[]
        for group,items in [('result',files),('comparison',comparisons)]:
            for index,item in enumerate(items):
                name=(output.get('filename',allocated[index]+Path(item['path']).suffix) if group=='result'
                      else allocated[0]+'_original.png')
                target=workspace_target(str(directory/name),workspace)
                if group=='result' and 'filename' in output:
                    extensions={'png':{'.png'},'jpeg':{'.jpg','.jpeg'},'webp':{'.webp'}}
                    need(target.suffix.lower() in extensions[item['format']],'INPUT_INVALID','output.filename extension must match the actual encoded format.')
                plan.append((group,item,target,False))
        manifest=workspace_target(output['manifest_path'],workspace) if output.get('manifest_path') else None
        targets=[target for _,_,target,_ in plan]+([manifest] if manifest else [])
        canonical=[target.resolve() for target in targets]
        need(len(canonical)==len(set(canonical)),'INPUT_INVALID','Final images and manifest must use distinct paths.')
        need(not any(path in sources for path in canonical),'INPUT_INVALID','Final outputs must not replace source images.')
        fixed_targets=[target for _,_,target,automatic in plan if not automatic]+([manifest] if manifest else [])
        need(not any(target.exists() or target.is_symlink() for target in fixed_targets),'OUTPUT_EXISTS','Explicit output paths already exist; existing files were preserved.')
        final_files=[];final_comparisons=[]
        for group,item,target,automatic in plan:
            if group=='comparison':target=directory/(Path(final_files[0]['path']).stem+'_original.png')
            checkpoint('publish')
            source=Path(item['path'])
            expected_digest=file_digest(source)
            def copy_result(stream):
                with source.open('rb') as original:shutil.copyfileobj(original,stream,1024*1024)
            target=publish_atomic(target,copy_result)
            actual={**item,'path':str(target)}
            published.append(actual)
            actual.update(metadata(target))
            need(actual['width']==item['width'] and actual['height']==item['height'] and actual['format']==item['format'] and file_digest(target)==expected_digest,
                 'FILE_VERIFICATION_FAILED','Final output differs from the verified processing result.')
            actual['finalPathVerified']=True
            actual['sha256']=expected_digest
            (final_files if group=='result' else final_comparisons).append(actual)
        delivery={'files':[file['path'] for file in final_comparisons+final_files],
                  'finalPathsVerified':True,'manifestWritten':False}
        if manifest:
            checkpoint('manifest')
            listing={'outputs':[{'path':str(Path(file['path']).resolve().relative_to(workspace.resolve())).replace(os.sep,'/'),'type':'image'} for file in final_comparisons+final_files]}
            encoded_listing=(json.dumps(listing,ensure_ascii=False,indent=2)+'\n').encode('utf-8')
            publish_atomic(manifest,lambda stream:stream.write(encoded_listing))
            delivery.update(manifestPath=str(manifest),manifestWritten=True)
        return final_files,final_comparisons,delivery
    except Exception as cause:
        error=cause if isinstance(cause,Blocked) else Blocked('OUTPUT_WRITE_FAILED','Final workspace delivery failed.',cause=str(cause))
        available={file['path']:file for file in files+comparisons+published}
        error.details.update(availableFiles=list(available.values()),publishedFiles=published,
                             effectsState='partial_output',retryable=False,stage='deliver',manifestWritten=False)
        if error is cause:raise
        raise error from cause

def execute(payload):
    workspace=Path(payload["workspace_dir"]).expanduser()
    need(workspace.is_absolute(), "INPUT_INVALID", "A real Host workspace is required.")
    supplied=payload.get("operation_directory")
    if supplied:
        directory=Path(supplied)
        need(directory.is_absolute() and directory.is_dir() and directory.resolve().parent==workspace.resolve() and directory.name.startswith("native-image-"),"INPUT_INVALID","Invalid supervised operation directory.")
    else: directory=Path(tempfile.mkdtemp(prefix="native-image-",dir=workspace))
    global _deadline,_stage,_fetch_attempts
    _deadline=time.monotonic()+max(0.05,float(payload.get("processing_budget_ms",25000))/1000)
    _stage='validate';_fetch_attempts=[]
    started=time.monotonic();timings={}
    if payload.get('kind')=='batch_validate':
        common=resolve_output(payload.get('output'),workspace)
        jobs=payload['jobs'];starts=[];outputs=[];counters={};fixed=[];sources=set()
        for job in jobs:
            sources.update(Path(p).resolve() for p in job['source_image_paths'] if not str(p).startswith(('http://','https://')))
            comparison=job.get('comparison_source_path')
            if comparison and not str(comparison).startswith(('http://','https://')):sources.add(Path(comparison).resolve())
            output={'directory':common['directory'],**job.get('output',{})}
            validate_output(output,workspace,job['actions'],len(job['source_image_paths']))
            directory=workspace_target(output['directory'],workspace,allow_root=True)
            try:directory.mkdir(parents=True,exist_ok=True)
            except OSError as cause:raise Blocked('INPUT_INVALID','Output directory could not be created.',path=str(directory),cause=str(cause)) from cause
            stat=directory.stat();key=(stat.st_dev,stat.st_ino);start=counters.get(key,0)
            count=result_count(job['actions'],len(job['source_image_paths']))
            starts.append(start);outputs.append(output);counters[key]=start+count
            fmt=None
            for action in job['actions']:fmt=action.get('params',{}).get('format',fmt)
            if fmt is None and not str(job['source_image_paths'][0]).startswith(('http://','https://')):
                try:
                    with Image.open(job['source_image_paths'][0]) as image:fmt=image.format.lower()
                    if fmt not in ('png','jpeg','webp'):fmt='png'
                except (OSError,ValueError,Image.DecompressionBombError):pass  # The isolated job reports source failures.
            extensions={'png':('.png',),'jpeg':('.jpg',),'webp':('.webp',)}
            suffixes=extensions.get(fmt,('.png','.jpg','.jpeg','.webp'))
            if 'filename' in output:
                name=Path(output['filename'])
                if fmt=='jpeg' and name.suffix.lower() in ('.jpg','.jpeg'):names=[str(name)]
                else:names=[str(name) if name.suffix.lower()==ext else str(name.with_suffix(ext)) for ext in suffixes]
            else:names=['output-'+str(start+i)+ext for i in range(count) for ext in suffixes]
            fixed.extend(workspace_target(str(directory/name),workspace) for name in names)
            if job.get('compare_with_source'):
                fixed.append(workspace_target(str(directory/(Path(names[0]).stem+'_original.png')),workspace))
        keys=[str(p.resolve()).casefold() for p in fixed]
        need(len(keys)==len(set(keys)),'INPUT_INVALID','Batch output paths must be unique after format correction.')
        for target in fixed:
            need(target.resolve() not in sources,'INPUT_INVALID','Outputs must not replace any batch source.')
            need(not target.exists() and not target.is_symlink(),'OUTPUT_EXISTS','A batch output already exists. Omit output.directory to allocate a new task directory, or choose an unused explicit destination.',targetPath=str(target))
        manifest=workspace_target(common['manifest_path'],workspace) if common.get('manifest_path') else None
        if manifest:
            need(manifest.suffix.lower()=='.json','INPUT_INVALID','Manifest must be a .json path.')
            validate_directory_path(manifest.parent)
            need(not manifest.exists() and not manifest.is_symlink(),'OUTPUT_EXISTS','Batch manifest already exists.')
            need(manifest.resolve() not in sources and str(manifest.resolve()).casefold() not in keys,'INPUT_INVALID','Manifest conflicts with a source or output.')
        return {'success':True,'sources':[],'files':[],'workspace':str(workspace.resolve()),'requestedWorkspace':payload['workspace_dir'],
                'jobOutputs':outputs,'jobStarts':starts,'output':common}
    if payload.get('kind')=='batch_manifest':
        files=payload['files']
        for file in files:
            target=workspace_target(file['path'],workspace)
            need(target.is_file() and file_digest(target)==file.get('sha256'),'FILE_VERIFICATION_FAILED','Batch output changed before manifest publication.')
        manifest=workspace_target(payload['manifest_path'],workspace)
        listing={'outputs':[{'path':str(Path(f['path']).resolve().relative_to(workspace.resolve())).replace(os.sep,'/'),'type':'image'} for f in files]}
        manifest_bytes=(json.dumps(listing,ensure_ascii=False,indent=2)+'\n').encode('utf-8')
        publish_atomic(manifest,lambda stream:stream.write(manifest_bytes))
        return {'success':True,'sources':[],'files':[],'workspace':str(workspace.resolve()),'requestedWorkspace':payload['workspace_dir'],
                'outputDelivery':{'manifestWritten':True,'manifestPath':str(manifest)}}
    sources=payload["sources"]
    name_stem=source_stem(sources[0]) if isinstance(sources,list) and sources else 'image'
    download_attempts=payload.get('source_download_attempts',3)
    need(positive(download_attempts) and download_attempts<=5,'INPUT_INVALID','source_download_attempts must be an integer from 1 to 5.')
    need(isinstance(sources,list) and len(sources) >= 1, "INPUT_INVALID", "Provide at least one source image.")
    need(not payload.get("compare_with_source") or len(sources)==1,"INPUT_INVALID","Source comparison requires one input image.")
    output=resolve_output(payload.get('output'),workspace)
    payload={**payload,'output':output}
    validate_output(output,workspace,payload.get('actions',[]),len(sources))
    if output.get('manifest_path'):
        manifest=workspace_target(output['manifest_path'],workspace)
        need(not manifest.exists() and not manifest.is_symlink(),'OUTPUT_EXISTS','Output manifest already exists.')
    _stage='source_fetch'
    download_started=time.monotonic()
    if len(sources)>1:
        with ThreadPoolExecutor(max_workers=min(4,len(sources))) as pool:
            paths=list(pool.map(lambda pair:fetch(pair[1],directory,pair[0],download_attempts),enumerate(sources)))
    else:paths=[fetch(sources[0],directory,0,download_attempts)]
    actions=payload.get('actions',[])
    preflight_checks=[]
    if payload.get('kind')!='inspect':
        need(isinstance(actions,list) and len(actions)>0,'INPUT_INVALID','Native actions are required.')
        _stage='preflight'
        preflight_started=time.monotonic()
        try:
            sizes=[]
            for path in paths:
                try:
                    with Image.open(path) as header:
                        sizes.append(header.size[::-1] if header.getexif().get(274,1) in (5,6,7,8) else header.size)
                except (OSError,ValueError) as cause:
                    raise Blocked('SOURCE_DECODE_FAILED','A source image header could not be read.',stage='source_fetch',retryable=False,effectsState='no_output') from cause
            preflight_checks=preflight_chain(sizes,actions,payload.get('ui_locale','zh'))
        finally:
            timings['preflight_ms']=round((time.monotonic()-preflight_started)*1000,3)
        _stage='source_fetch'
    leading_resize=payload.get('actions',[{}])[0] if payload.get('actions') else {}
    try:images=[load(path,leading_resize.get('params',{}) if leading_resize.get('op')=='resize' and not payload.get('compare_with_source') and len(paths)==1 else None) for path in paths]
    except Blocked:raise
    except Exception as cause:raise Blocked('SOURCE_DECODE_FAILED','A source image could not be decoded.',stage='source_fetch',retryable=False,effectsState='no_output') from cause
    facts=[metadata(path,image) for path,image in zip(paths,images)]
    for fact,image in zip(facts,images):
        fact['sourceDecode']=image.info.get('nativeSourceDecode',{})
        original_size=fact['sourceDecode'].get('originalSize')
        if original_size:fact.update(width=original_size[0],height=original_size[1])
    timings["source_ms"]=round(max(0,(time.monotonic()-download_started)*1000-timings.get('preflight_ms',0)),3)
    checkpoint("sources")
    if payload.get("kind")=="inspect":
        return {"success":True,"sources":facts,"files":[],"workspace":str(workspace.resolve()),"requestedWorkspace":payload["workspace_dir"]}
    actions=payload.get("actions",[])
    need(isinstance(actions,list) and len(actions)>0, "INPUT_INVALID", "Native actions are required.")
    # Resolve from decoded source metadata, never from a URL or filename suffix.
    output_format=facts[0]['format'] if facts[0]['format'] in ('png','jpeg','webp') else 'png'
    for action in actions:
        output_format=action.get('params',{}).get('format',output_format)
    output=payload.get('output') or {}
    if 'filename' in output:
        extensions={'png':{'.png'},'jpeg':{'.jpg','.jpeg'},'webp':{'.webp'}}
        need(output_format in extensions,'INPUT_INVALID','Supported native output formats: png, jpeg, webp.')
        if Path(output['filename']).suffix.lower() not in extensions[output_format]:
            suffix='.jpg' if output_format=='jpeg' else '.'+output_format
            output={**output,'filename':str(Path(output['filename']).with_suffix(suffix))}
            payload={**payload,'output':output}
    if output:
        fixed=[workspace_target(str(Path(output['directory'])/output['filename']),workspace)] if output.get('filename') else []
        if output.get('manifest_path'):fixed.append(workspace_target(output['manifest_path'],workspace))
        if output.get('filename') and payload.get('compare_with_source'):
            fixed.append(workspace_target(str(Path(output['directory'])/(Path(output['filename']).stem+'_original.png')),workspace))
        source_targets={Path(p).resolve() for p in paths}
        need(len(set(fixed))==len(fixed) and not any(p.resolve() in source_targets for p in fixed),'INPUT_INVALID','Outputs must be distinct and must not replace sources.')
        need(not any(p.exists() or p.is_symlink() for p in fixed),'OUTPUT_EXISTS','Explicit output paths already exist.')
    start=payload.get('output_start',0)
    need(type(start) is int and start>=0,'INPUT_INVALID','Invalid output result index.')
    count=result_count(actions,len(sources))
    if 'filename' not in output:
        targets=[workspace_target(str(Path(output['directory'])/result_filename(None,start+i,count,output_format)),workspace) for i in range(count)]
        if payload.get('compare_with_source'):targets.append(targets[0].with_name(targets[0].stem+'_original.png'))
        need(not any(p.exists() or p.is_symlink() for p in targets),'OUTPUT_EXISTS','Output paths already exist; existing files were preserved.')
    export_options={'format':output_format,'ui_locale':payload.get('ui_locale','zh')}
    context={"directory":directory,"checks":[],"output_format":output_format,"ui_locale":payload.get('ui_locale','zh')}
    effective_actions=[]
    _stage='process'
    processing_started=time.monotonic()
    for index,action in enumerate(actions):
        checkpoint("action")
        need(action.get("op")!="compress" or index==len(actions)-1, "INPUT_INVALID", "Byte compression must be the final native step.")
        for key in ("format","quality","background","lossless","progressive","subsampling"):
            if key in action.get("params",{}):
                export_options[key]=action["params"][key]
        before=images
        check_start=len(context['checks'])
        try:
            images=apply(images,action,context)
        except Blocked as error:
            if index>0:
                error.details['availableFiles']=[]
                error.details['completedActions']=actions[:index]
                error.details['pendingActions']=actions[index:]
                for n,image in enumerate(images):
                    try:
                        error.details['availableFiles'].append(save(image,{'format':'png'},directory,n))
                    except Exception as snapshot_error:
                        error.details.setdefault('partialOutputErrors',[]).append({
                            'index':n,'code':getattr(snapshot_error,'code',type(snapshot_error).__name__),
                            'message':str(snapshot_error)})
                        error.details['effectsUnknown']=True
            raise
        if action['op'] not in ('resize','crop','split','rotate','pad','stitch','grid','flip'):
            context['checks'].append({'op':action['op'],'effective_params':action.get('params',{}),'inputSizes':[list(im.size) for im in before],'outputSizes':[list(im.size) for im in images],'verificationStage':'before_encoding'})
        if action["op"]=="flip":
            expected=(ImageOps.mirror(before[0]) if action["params"]["direction"]=="horizontal" else ImageOps.flip(before[0])).convert("RGBA")
            actual=images[0].convert("RGBA")
            actual_bytes=actual.tobytes();source_bytes=before[0].convert("RGBA").tobytes()
            need(actual.size==expected.size and actual_bytes==expected.tobytes(),"FILE_VERIFICATION_FAILED","The actual pixels do not match the requested mirror transform.")
            source_hash=hashlib.sha256(source_bytes).hexdigest();result_hash=hashlib.sha256(actual_bytes).hexdigest()
            context["checks"].append({"op":"flip","direction":action["params"]["direction"],"verified":True,"verification_stage":"before_encoding","source_pixel_sha256":source_hash,"result_pixel_sha256":result_hash,"visually_unchanged":source_hash==result_hash})
        resolved=next((check['effective_params'] for check in context['checks'][check_start:] if 'effective_params' in check),action.get('params',{}))
        effective_actions.append({'op':action['op'],'params':resolved})
    timings["process_ms"]=round((time.monotonic()-processing_started)*1000,3)
    _stage='encode';checkpoint("encode")
    encode_started=time.monotonic()
    last=actions[-1]
    base={**export_options,**last.get("params",{})}
    files=[]
    for i,image in enumerate(images):
        p={**base}
        if last["op"]=="compress":
            p.setdefault("format",facts[0]["format"] if facts[0]["format"] in ("png","jpeg","webp") else "png")
        try:
            if len(actions)==1 and last['op']=='convert' and set(last.get('params',{}))=={'format'} and p['format']==facts[0]['format']:
                target=directory/result_filename(name_stem,0,1,p['format'])
                shutil.copyfile(paths[0],target)
                info=metadata(target)
                info['encoding']={'lossy':True if p['format']=='jpeg' else False if p['format']=='png' else None,'quality':None,'reencoded':False,'sourceBytesPreserved':True,'decodedPixelsPreserved':True}
                files.append(info)
            else:files.append(save(image,p,directory,i,name_stem,len(images)))
        except Blocked as error:
            error.details["availableFiles"]=files
            error.details["workspace"]=str(workspace.resolve())
            error.details["requestedWorkspace"]=payload["workspace_dir"]
            if files:error.details['effectsState']='partial_output'
            raise
    timings["encode_ms"]=round((time.monotonic()-encode_started)*1000,3)
    comparisons=[]
    try:
        checkpoint("output")
        if payload.get("compare_with_source") is True:
            need(len(paths)==1,"INPUT_INVALID","Source comparison requires one input image.")
            original=directory/'output-0_original.png'
            comparison_path=fetch(payload["comparison_source_path"],directory,"comparison",download_attempts) if payload.get("comparison_source_path") else paths[0]
            comparison_data, _ = encoded(load(comparison_path), "png", {})
            original.write_bytes(comparison_data)
            comparisons=[{**metadata(original),"role":"source_comparison"}]
    except Exception as cause:
        error=cause if isinstance(cause,Blocked) else Blocked("COMPARISON_FAILED","The source comparison could not be produced.")
        error.details.update(availableFiles=files,workspace=str(workspace.resolve()),requestedWorkspace=payload["workspace_dir"],effectsState='partial_output',retryable=False,phase='comparison')
        if error is cause:
            raise
        raise error from cause
    delivery_started=time.monotonic()
    files,comparisons,output_delivery=deliver_output(payload.get('output'),files,comparisons,workspace,paths,start)
    if output_delivery:timings['delivery_ms']=round((time.monotonic()-delivery_started)*1000,3)
    return {"success":True,"sources":facts,"files":files,"comparisons":comparisons,"operationChecks":context["checks"],"effectiveActions":effective_actions,"sourceFetchAttempts":_fetch_attempts,"workspace":str(workspace.resolve()),"requestedWorkspace":payload["workspace_dir"],"nativeOperations":[a["op"] for a in actions],"preflightChecks":preflight_checks,
            **({'outputDelivery':output_delivery} if output_delivery else {}),
            "dimensionVerification":"native_measured","quality":"file_properties_verified","timings":{**timings,"worker_ms":round((time.monotonic()-started)*1000,3)}}

def main():
    global Image,ImageOps,ImageColor,ImageFilter
    try:
        try:
            from PIL import Image, ImageOps, ImageColor, ImageFilter
            # Input size is governed by the operation-aware loader. Keep the
            # explicit output/intermediate budget, byte cap and runtime deadline.
            Image.MAX_IMAGE_PIXELS = None
        except ImportError as cause:
            raise Blocked("CAPABILITY_REQUIRED","Host-managed Pillow is required; this workflow does not install packages.") from cause
        need(hasattr(Image,"Resampling") and hasattr(ImageOps,"contain"),"CAPABILITY_REQUIRED","Host-managed Pillow must support Resampling and contain.")
        if sys.argv[1]=='--request-file':
            with open(sys.argv[2],encoding='utf-8') as request:payload=json.load(request)
        else:payload=json.loads(sys.argv[1])
        result=execute(payload)
        print(json.dumps(result,ensure_ascii=False))
        return 0
    except Blocked as error:
        print(json.dumps({"success":False,"code":error.code,"message":str(error),"details":{"stage":_stage,"retryable":False,"effectsState":"unknown" if error.details.get('effectsUnknown') else 'partial_output' if error.details.get('availableFiles') else 'no_output',**error.details,"cause":repr(error.__cause__) if error.__cause__ else None,"traceback":traceback.format_exc()}},ensure_ascii=False))
        return 1
    except Exception as error:
        print(json.dumps({"success":False,"code":"NATIVE_"+_stage.upper()+"_FAILED","message":str(error),"errorType":type(error).__name__,"details":{"stage":_stage,"retryable":False,"effectsState":"unknown","traceback":traceback.format_exc()}},ensure_ascii=False))
        return 1

if __name__=="__main__":
    raise SystemExit(main())

