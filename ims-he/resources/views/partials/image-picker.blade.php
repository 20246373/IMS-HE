{{--
 Photo picker that adds photos one batch at a time, shows thumbnails with a remove button and shrinks big phone
 photos in the browser before upload (so they stay under the server's upload limit).
 Pass: $id (unique on the page), $max (most photos), $name (default photos[]), $showErrors (default true).
 Validation errors for "photos" and "photos.*" are listed under the picker.
--}}
@php
 $pickerName = $name ?? 'photos[]';
 $pickerErrors = ($showErrors ?? true)
  ? collect($errors->get('photos'))->merge(collect($errors->get('photos.*'))->flatten())->unique()
  : collect();
@endphp
<div class="img-picker" data-max="{{ $max }}">
 <input class="img-picker-input" id="{{ $id }}" type="file" name="{{ $pickerName }}" accept="image/jpeg,image/png,image/webp" multiple>
 <label for="{{ $id }}" class="img-picker-btn">+ Add photos</label>
 <span class="img-picker-note">Up to {{ $max }} photos (JPG, PNG or WebP)</span>
 <div class="img-picker-previews"></div>
 <div class="img-picker-msg field-error" role="alert" @if($pickerErrors->isEmpty()) hidden @endif>
  @foreach($pickerErrors as $message){{ $message }}@if(! $loop->last)<br>@endif @endforeach
 </div>
</div>

@once
@push('head')
<style>
.img-picker { margin-top: .25rem; }
.img-picker .img-picker-input { position: absolute; width: 1px !important; height: 1px !important; padding: 0; margin: 0; opacity: 0; overflow: hidden; pointer-events: none; }
.img-picker .img-picker-btn { display: inline-block; margin: 0; padding: .4rem .8rem; border: 1px dashed #1f3a5f; border-radius: 8px; color: #1f3a5f; background: #f8fafc; cursor: pointer; font-size: .9rem; }
.img-picker .img-picker-btn:hover, .img-picker-input:focus-visible + .img-picker-btn { background: #e8eef6; }
.img-picker-note { margin-left: .5rem; font-size: .8rem; color: #6b7280; }
.img-picker-previews { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .5rem; }
.img-thumb { position: relative; width: 84px; height: 84px; }
.img-thumb img { width: 100%; height: 100%; object-fit: cover; border: 1px solid #dde2e8; border-radius: 8px; display: block; }
.img-thumb button { position: absolute; top: -6px; right: -6px; width: 22px; min-width: 0 !important; height: 22px !important; padding: 0 !important; border-radius: 50%; background: #b42318; color: #fff; font-size: 14px; line-height: 1; display: flex; align-items: center; justify-content: center; margin: 0; }
.img-thumb.busy::after { content: ''; position: absolute; inset: 0; background: rgba(255,255,255,.7); border-radius: 8px; }
</style>
@endpush

@push('scripts')
<script>
(function () {
 // Every photo is re-encoded as a JPEG of about 1 MB or less, so it passes even PHP's default 2 MB upload limit.
 var MAX_SIDE = 1600, TARGET = 1000 * 1024, TYPES = ['image/jpeg', 'image/png', 'image/webp'];

 function decode(file) {
  if (window.createImageBitmap) {
   return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return viaImage(file); });
  }
  return viaImage(file);
 }
 function viaImage(file) {
  return new Promise(function (resolve, reject) {
   var url = URL.createObjectURL(file), img = new Image();
   img.onload = function () { URL.revokeObjectURL(url); resolve(img); };
   img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
   img.src = url;
  });
 }
 function toBlob(canvas, quality) {
  return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', quality); });
 }

 // Resolves to a smaller File, or rejects when the photo cannot be read / made small enough.
 function shrink(file) {
  return decode(file).then(function (src) {
   var w = src.width || src.naturalWidth, h = src.height || src.naturalHeight;
   var scale = Math.min(1, MAX_SIDE / Math.max(w, h));
   var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d');
   function attempt(scale, quality) {
    canvas.width = Math.max(1, Math.round(w * scale));
    canvas.height = Math.max(1, Math.round(h * scale));
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(src, 0, 0, canvas.width, canvas.height);
    return toBlob(canvas, quality).then(function (blob) {
     if (!blob) throw new Error('encode');
     if (blob.size <= TARGET || (scale < 0.3 && quality <= 0.5)) return blob;
     return quality > 0.55 ? attempt(scale, quality - 0.1) : attempt(scale * 0.8, quality);
    });
   }
   return attempt(scale, 0.85).then(function (blob) {
    if (src.close) src.close();
    if (blob.size > TARGET * 2) throw new Error('size');
    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
   });
  });
 }

 function setup(picker) {
  var input = picker.querySelector('.img-picker-input'),
      previews = picker.querySelector('.img-picker-previews'),
      msg = picker.querySelector('.img-picker-msg'),
      max = Number(picker.dataset.max) || 4,
      form = input.form, files = [], busy = 0;

  function say(text) { msg.innerHTML = ''; msg.textContent = text; msg.hidden = !text; }
  function lockSubmit(lock) {
   if (!form) return;
   form.querySelectorAll('button[type=submit], button:not([type])').forEach(function (b) { b.disabled = lock; });
  }
  function sync() {
   var dt = new DataTransfer();
   files.forEach(function (f) { dt.items.add(f); });
   input.files = dt.files;
   previews.innerHTML = '';
   files.forEach(function (f, i) {
    var box = document.createElement('div'), img = document.createElement('img'), rm = document.createElement('button');
    box.className = 'img-thumb';
    img.src = URL.createObjectURL(f); img.alt = 'Selected photo ' + (i + 1);
    rm.type = 'button'; rm.textContent = '\u00d7'; rm.setAttribute('aria-label', 'Remove photo ' + (i + 1));
    rm.addEventListener('click', function () { files.splice(i, 1); say(''); sync(); });
    box.appendChild(img); box.appendChild(rm); previews.appendChild(box);
   });
  }

  input.addEventListener('change', function () {
   var picked = Array.prototype.slice.call(input.files), notes = [];
   input.value = '';
   if (!picked.length) return;
   var room = max - files.length;
   var good = picked.filter(function (f) {
    if (TYPES.indexOf(f.type) === -1) { notes.push(f.name + ' is not a JPG, PNG or WebP photo.'); return false; }
    return true;
   });
   if (good.length > room) { notes.push('You can attach up to ' + max + ' photos.'); good = good.slice(0, Math.max(0, room)); }
   say(notes.join(' '));
   if (!good.length) return;

   busy++; lockSubmit(true);
   Promise.all(good.map(function (f) {
    return shrink(f).catch(function () { notes.push(f.name + ' could not be read. Try a JPG or PNG photo.'); return null; });
   })).then(function (done) {
    done.forEach(function (f) { if (f) files.push(f); });
    say(notes.join(' '));
    sync();
   }).finally(function () { busy--; if (!busy) lockSubmit(false); });
  });
 }

 document.querySelectorAll('.img-picker').forEach(setup);
})();
</script>
@endpush
@endonce
