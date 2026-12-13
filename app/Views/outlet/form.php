<?php
/** @var array|null $outlet @var array $errors @var list<array> $others */
$isNew = $outlet === null;
$val = static function (string $key) use ($outlet) {
    $old = old($key);
    if ($old !== null) return (string) $old;
    if ($outlet === null) return '';
    $v = $outlet[$key] ?? '';
    if (in_array($key, ['latitude', 'longitude'], true) && $v !== null && $v !== '') return number_format((float) $v, 6, '.', '');
    return (string) $v;
};
$err = static fn (string $key) => isset($errors[$key]) ? '<div class="invalid-feedback d-block">' . esc($errors[$key]) . '</div>' : '';
$bad = static fn (string $key) => isset($errors[$key]) ? ' is-invalid' : '';
$neighbours = array_values(array_filter($others, static fn ($o) => $o['latitude'] !== null));
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    #pickerMap { height: 420px; border-radius: .5rem; cursor: crosshair; }
    .search-results { position: absolute; z-index: 1000; left: 0; right: 0; max-height: 240px; overflow: auto; }
</style>

<?php if ($errors !== []): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> Periksa kembali isian yang ditandai merah.</div>
<?php endif; ?>

<form action="<?= base_url($isNew ? 'outlet/store' : 'outlet/update/' . $outlet['id_outlet']) ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <div class="row">
        <div class="col-lg-5 mb-3">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title mb-0"><?= $isNew ? 'Data cabang baru' : 'Data outlet' ?></h3></div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="nama">Nama outlet <span class="text-danger">*</span></label>
                        <input type="text" id="nama" name="nama" class="form-control<?= $bad('nama') ?>" value="<?= esc($val('nama')) ?>" maxlength="100" required placeholder="Sparkleen Laundry Depok">
                        <?= $err('nama') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="kode">Kode</label>
                        <input type="text" id="kode" name="kode" class="form-control text-uppercase<?= $bad('kode') ?>" value="<?= esc($val('kode')) ?>" maxlength="20" placeholder="Otomatis, mis. CBG-02">
                        <?= $err('kode') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="alamat">Alamat</label>
                        <textarea id="alamat" name="alamat" rows="3" class="form-control<?= $bad('alamat') ?>" maxlength="1000" placeholder="Jl. ..., Kel. ..., Kec. ..."><?= esc($val('alamat')) ?></textarea>
                        <?= $err('alamat') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="no_wa">Nomor WhatsApp</label>
                        <input type="tel" id="no_wa" name="no_wa" class="form-control<?= $bad('no_wa') ?>" value="<?= esc($val('no_wa')) ?>" maxlength="20" placeholder="081234567890">
                        <div class="form-text">Dipakai tombol WhatsApp & Telepon di aplikasi pelanggan.</div>
                        <?= $err('no_wa') ?>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label fw-semibold" for="jam_buka">Jam buka</label>
                            <input type="time" id="jam_buka" name="jam_buka" class="form-control<?= $bad('jam_buka') ?>" value="<?= esc($val('jam_buka')) ?>">
                            <?= $err('jam_buka') ?>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label fw-semibold" for="jam_tutup">Jam tutup</label>
                            <input type="time" id="jam_tutup" name="jam_tutup" class="form-control<?= $bad('jam_tutup') ?>" value="<?= esc($val('jam_tutup')) ?>">
                            <?= $err('jam_tutup') ?>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label fw-semibold" for="latitude">Latitude</label>
                            <input type="text" id="latitude" name="latitude" class="form-control<?= $bad('latitude') ?>" value="<?= esc($val('latitude')) ?>" inputmode="decimal" placeholder="-6.359488">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label fw-semibold" for="longitude">Longitude</label>
                            <input type="text" id="longitude" name="longitude" class="form-control<?= $bad('latitude') ?>" value="<?= esc($val('longitude')) ?>" inputmode="decimal" placeholder="106.833117">
                        </div>
                        <div class="col-12"><?= $err('latitude') ?></div>
                    </div>
                    <?php if (!$isNew && $outlet['koordinat_dari_env']): ?>
                        <div class="form-text text-info"><i class="fas fa-info-circle"></i> Titik ini masih dari variabel Railway. Simpan untuk memindahkannya ke database.</div>
                    <?php endif; ?>
                </div>
                <div class="card-footer d-flex">
                    <a href="<?= base_url('outlet') ?>" class="btn btn-secondary"><i class="fas fa-arrow-left me-1"></i> Kembali</a>
                    <button type="submit" class="btn btn-primary ms-auto"><i class="fas fa-save me-1"></i> <?= $isNew ? 'Simpan cabang' : 'Simpan perubahan' ?></button>
                </div>
            </div>
        </div>

        <div class="col-lg-7 mb-3">
            <div class="card h-100">
                <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-crosshairs me-2"></i>Titik lokasi di peta</h3></div>
                <div class="card-body">
                    <div class="position-relative mb-2">
                        <div class="input-group">
                            <input type="search" id="placeSearch" class="form-control" placeholder="Cari alamat, atau tempel link Google Maps / koordinat" autocomplete="off">
                            <button type="button" id="placeSearchBtn" class="btn btn-outline-primary"><i class="fas fa-search"></i></button>
                        </div>
                        <div id="searchResults" class="list-group search-results shadow-sm"></div>
                    </div>
                    <div id="pickerMap" role="application" aria-label="Peta pemilih titik outlet"></div>
                    <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
                        <button type="button" id="useMyLocation" class="btn btn-outline-secondary btn-sm"><i class="fas fa-location-arrow me-1"></i> Lokasi saya</button>
                        <button type="button" id="clearPoint" class="btn btn-outline-danger btn-sm"><i class="fas fa-times me-1"></i> Hapus titik</button>
                        <span id="pickerHint" class="small text-secondary ms-auto">Klik peta atau geser pin untuk memindahkan titik.</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
    const latInput = document.getElementById('latitude');
    const lngInput = document.getElementById('longitude');
    const hint = document.getElementById('pickerHint');
    const results = document.getElementById('searchResults');
    const neighbours = <?= json_encode(array_map(static fn ($o) => ['nama' => $o['nama'], 'lat' => $o['latitude'], 'lng' => $o['longitude']], $neighbours), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const fallback = neighbours.length ? [neighbours[0].lat, neighbours[0].lng] : [-6.2, 106.816666];

    const map = L.map('pickerMap');
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
    neighbours.forEach(function (o) {
        const label = document.createElement('span');
        label.textContent = o.nama;
        L.circleMarker([o.lat, o.lng], { radius: 6, color: '#fff', weight: 2, fillColor: '#6c757d', fillOpacity: 1 }).bindTooltip(label).addTo(map);
    });

    let marker = null;
    const valid = (lat, lng) => Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180 && !(lat === 0 && lng === 0);
    function setPoint(lat, lng, zoom) {
        lat = Math.round(lat * 1e6) / 1e6; lng = Math.round(lng * 1e6) / 1e6;
        latInput.value = lat.toFixed(6); lngInput.value = lng.toFixed(6);
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true, autoPan: true }).addTo(map);
            marker.on('dragend', function () { const p = marker.getLatLng(); setPoint(p.lat, p.lng); });
        } else {
            marker.setLatLng([lat, lng]);
        }
        if (zoom) map.setView([lat, lng], zoom);
        hint.textContent = 'Titik: ' + lat.toFixed(6) + ', ' + lng.toFixed(6);
    }
    function readInputs() {
        const lat = parseFloat(latInput.value.replace(',', '.'));
        const lng = parseFloat(lngInput.value.replace(',', '.'));
        return valid(lat, lng) ? [lat, lng] : null;
    }

    const start = readInputs();
    if (start) setPoint(start[0], start[1], 17); else map.setView(fallback, neighbours.length ? 13 : 11);
    map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng); });
    [latInput, lngInput].forEach(function (el) {
        el.addEventListener('change', function () { const p = readInputs(); if (p) setPoint(p[0], p[1], 17); });
    });

    document.getElementById('clearPoint').addEventListener('click', function () {
        latInput.value = ''; lngInput.value = '';
        if (marker) { map.removeLayer(marker); marker = null; }
        hint.textContent = 'Titik dihapus. Klik peta untuk memilih lagi.';
    });

    document.getElementById('useMyLocation').addEventListener('click', function () {
        if (!navigator.geolocation) { hint.textContent = 'Browser tidak mendukung lokasi.'; return; }
        hint.textContent = 'Mencari lokasi…';
        navigator.geolocation.getCurrentPosition(
            function (pos) { setPoint(pos.coords.latitude, pos.coords.longitude, 18); },
            function () { hint.textContent = 'Lokasi tidak bisa dibaca. Izinkan akses lokasi di browser.'; },
            { enableHighAccuracy: true, timeout: 10000 }
        );
    });

    // Link Google Maps (@lat,lng / q=lat,lng / !3dlat!4dlng) atau "lat, lng".
    function parseCoords(text) {
        const patterns = [/@(-?\d+\.\d+),\s*(-?\d+\.\d+)/, /!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/, /[?&](?:q|query|ll|destination)=(-?\d+\.?\d*),\s*(-?\d+\.?\d*)/, /^\s*(-?\d{1,2}(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:[.,]\d+)?)\s*$/];
        for (const re of patterns) {
            const m = text.match(re);
            if (m) {
                const lat = parseFloat(m[1].replace(',', '.')), lng = parseFloat(m[2].replace(',', '.'));
                if (valid(lat, lng)) return [lat, lng];
            }
        }
        return null;
    }

    function showResults(items) {
        results.replaceChildren();
        items.forEach(function (item) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action small';
            btn.textContent = item.display_name;
            btn.addEventListener('click', function () { setPoint(parseFloat(item.lat), parseFloat(item.lon), 18); results.replaceChildren(); });
            results.appendChild(btn);
        });
    }

    async function search() {
        const q = document.getElementById('placeSearch').value.trim();
        if (!q) return;
        const coords = parseCoords(q);
        if (coords) { setPoint(coords[0], coords[1], 18); results.replaceChildren(); return; }
        if (/maps\.app\.goo\.gl|goo\.gl\/maps/.test(q)) {
            hint.textContent = 'Link pendek Google Maps tidak bisa dibaca. Buka link-nya, lalu salin angka koordinat (mis. -6.35, 106.83).';
            return;
        }
        hint.textContent = 'Mencari…';
        try {
            const url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=6&countrycodes=id&accept-language=id&q=' + encodeURIComponent(q);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const items = res.ok ? await res.json() : [];
            showResults(items);
            hint.textContent = items.length ? 'Pilih hasil yang paling sesuai, lalu rapikan dengan menggeser pin.' : 'Alamat tidak ditemukan. Coba kata kunci lain atau klik peta.';
        } catch (e) {
            hint.textContent = 'Pencarian gagal. Klik peta atau tempel koordinat.';
        }
    }
    document.getElementById('placeSearchBtn').addEventListener('click', search);
    document.getElementById('placeSearch').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); search(); }
    });
})();
</script>
