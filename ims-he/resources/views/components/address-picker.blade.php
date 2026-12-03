{{--
  Region > Province > City > Barangay dropdowns (limited to the delivery area in config/delivery.php) + street.
  Usage: <x-address-picker uid="add" :use-old="true" />            (new address)
         <x-address-picker :uid="'edit-'.$a->address_id" :values="[...]" />   (saved address)
--}}
@props(['uid' => 'addr', 'values' => [], 'useOld' => false])
@php
    $pick = fn (string $key) => $useOld ? old($key, $values[$key] ?? null) : ($values[$key] ?? null);
    $initial = [
        'region' => $pick('region'), 'province' => $pick('province'),
        'city' => $pick('city'), 'barangay' => $pick('barangay'),
    ];
@endphp
<div class="address-picker" data-address-picker data-tree='@json(\App\Support\DeliveryArea::tree())' data-initial='@json($initial)'>
    <p style="margin:0 0 .5rem;color:#4b5563;font-size:.9rem;">We deliver only within Cordon, Isabela.</p>
    <div class="form-grid">
        <div class="field">
            <label for="{{ $uid }}-region" class="required">Region</label>
            <select id="{{ $uid }}-region" name="region" data-level="region" required></select>
            @if($useOld)@error('region')<div class="field-error">{{ $message }}</div>@enderror @endif
        </div>
        <div class="field">
            <label for="{{ $uid }}-province" class="required">Province</label>
            <select id="{{ $uid }}-province" name="province" data-level="province" required></select>
            @if($useOld)@error('province')<div class="field-error">{{ $message }}</div>@enderror @endif
        </div>
        <div class="field">
            <label for="{{ $uid }}-city" class="required">City / Municipality</label>
            <select id="{{ $uid }}-city" name="city" data-level="city" required></select>
            @if($useOld)@error('city')<div class="field-error">{{ $message }}</div>@enderror @endif
        </div>
        <div class="field">
            <label for="{{ $uid }}-barangay" class="required">Barangay</label>
            <select id="{{ $uid }}-barangay" name="barangay" data-level="barangay" required></select>
            @if($useOld)@error('barangay')<div class="field-error">{{ $message }}</div>@enderror @endif
        </div>
    </div>
    <div class="field">
        <label for="{{ $uid }}-street" class="required">House no. / Street / Purok</label>
        <input id="{{ $uid }}-street" type="text" name="street" maxlength="100" required
               value="{{ $pick('street') }}" autocomplete="address-line1">
        @if($useOld)@error('street')<div class="field-error">{{ $message }}</div>@enderror @endif
    </div>
</div>

@once
@push('scripts')
<script>
 // Cascading dropdowns: choosing a region fills the provinces, then cities, then barangays.
 // A level with only one choice is selected automatically.
 (function () {
  function fill(select, items, selected, placeholder) {
   select.innerHTML = '';
   var first = document.createElement('option');
   first.value = ''; first.textContent = placeholder;
   select.appendChild(first);
   items.forEach(function (name) {
    var o = document.createElement('option');
    o.value = name; o.textContent = name;
    if (name === selected) o.selected = true;
    select.appendChild(o);
   });
   if (!select.value && items.length === 1) select.value = items[0];
  }

  document.querySelectorAll('[data-address-picker]').forEach(function (box) {
   var tree = JSON.parse(box.dataset.tree);
   var s = {};
   ['region', 'province', 'city', 'barangay'].forEach(function (l) { s[l] = box.querySelector('[data-level=' + l + ']'); });

   function build(v) {
    fill(s.region, Object.keys(tree), v.region, 'Select region');
    var provinces = tree[s.region.value] || {};
    fill(s.province, Object.keys(provinces), v.province, 'Select province');
    var cities = provinces[s.province.value] || {};
    fill(s.city, Object.keys(cities), v.city, 'Select city / municipality');
    fill(s.barangay, cities[s.city.value] || [], v.barangay, 'Select barangay');
   }

   ['region', 'province', 'city'].forEach(function (level) {
    s[level].addEventListener('change', function () {
     build({ region: s.region.value, province: s.province.value, city: s.city.value, barangay: '' });
    });
   });
   build(JSON.parse(box.dataset.initial));
  });
 })();
</script>
@endpush
@endonce
