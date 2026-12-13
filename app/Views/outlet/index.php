<?php
/** @var list<array> $outlets @var array $stats @var bool $isOwner */
$main = null;
foreach ($outlets as $o) { if ($o['is_utama']) { $main = $o; break; } }
$pins = array_values(array_filter($outlets, static fn ($o) => $o['latitude'] !== null));
$rp = static fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.');
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    .outlet-map { height: 320px; border-radius: .5rem; }
    .outlet-card.is-off { opacity: .7; }
    .outlet-stat { font-size: .8rem; }
    .outlet-stat strong { display: block; font-size: 1rem; }
</style>

<?php if (session()->getFlashdata('success')): ?>
    <div class="alert alert-success alert-dismissible"><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        <i class="fas fa-check-circle me-1"></i> <?= esc(session()->getFlashdata('success')) ?></div>
<?php endif; ?>
<?php if (session()->getFlashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible"><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        <i class="fas fa-exclamation-circle me-1"></i> <?= esc(session()->getFlashdata('error')) ?></div>
<?php endif; ?>

<?php if ($main && $main['latitude'] === null): ?>
    <div class="alert alert-warning d-flex align-items-center gap-3">
        <i class="fas fa-map-marker-alt fa-lg"></i>
        <div class="flex-grow-1">
            <strong>Titik outlet utama belum diatur.</strong>
            Peta outlet di aplikasi pelanggan dan ongkir otomatis antar jemput belum berjalan sampai titiknya diisi.
        </div>
        <a href="<?= base_url('outlet/edit/' . $main['id_outlet']) ?>" class="btn btn-warning btn-sm text-dark">Atur titik</a>
    </div>
<?php elseif ($main && $main['koordinat_dari_env']): ?>
    <div class="alert alert-info d-flex align-items-center gap-3">
        <i class="fas fa-info-circle fa-lg"></i>
        <div class="flex-grow-1">Titik outlet utama saat ini dibaca dari variabel Railway. Buka <em>Ubah</em> lalu simpan agar tersimpan di database.</div>
        <a href="<?= base_url('outlet/edit/' . $main['id_outlet']) ?>" class="btn btn-info btn-sm">Ubah</a>
    </div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <h3 class="card-title mb-0"><i class="fas fa-map-marked-alt me-2"></i>Peta outlet</h3>
        <span class="ms-auto text-secondary small"><?= count($outlets) ?> outlet · <?= count(array_filter($outlets, static fn ($o) => $o['is_aktif'])) ?> aktif</span>
        <?php if ($isOwner): ?>
            <a href="<?= base_url('outlet/create') ?>" class="btn btn-primary btn-sm ms-3"><i class="fas fa-plus me-1"></i> Tambah Cabang</a>
        <?php endif; ?>
    </div>
    <div class="card-body p-2">
        <?php if ($pins === []): ?>
            <div class="text-center text-secondary py-5">
                <i class="fas fa-map fa-2x mb-2 opacity-50"></i>
                <p class="mb-0">Belum ada outlet dengan titik peta.</p>
            </div>
        <?php else: ?>
            <div id="outletMap" class="outlet-map" role="img" aria-label="Peta lokasi outlet"></div>
        <?php endif; ?>
    </div>
</div>

<div class="row">
    <?php foreach ($outlets as $o): $s = $stats[$o['id_outlet'] ?? 0] ?? []; ?>
        <div class="col-xl-4 col-md-6 mb-3">
            <div class="card h-100 outlet-card <?= $o['is_aktif'] ? '' : 'is-off' ?> <?= $o['is_utama'] ? 'card-primary card-outline' : '' ?>">
                <div class="card-body">
                    <div class="d-flex align-items-start gap-2 mb-2">
                        <div class="flex-grow-1">
                            <h5 class="mb-0"><?= esc($o['nama']) ?></h5>
                            <small class="text-secondary"><?= esc($o['kode']) ?></small>
                        </div>
                        <?php if ($o['is_utama']): ?><span class="badge text-bg-primary">Utama</span><?php endif; ?>
                        <span class="badge <?= $o['is_aktif'] ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $o['is_aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
                    </div>
                    <ul class="list-unstyled small mb-3">
                        <li class="mb-1"><i class="fas fa-map-pin fa-fw text-secondary me-1"></i><?= $o['alamat'] !== '' ? esc($o['alamat']) : '<span class="text-secondary">Alamat belum diisi</span>' ?></li>
                        <li class="mb-1"><i class="fab fa-whatsapp fa-fw text-secondary me-1"></i><?= $o['no_wa'] !== '' ? esc($o['no_wa']) : '<span class="text-secondary">WhatsApp belum diisi</span>' ?></li>
                        <li class="mb-1"><i class="far fa-clock fa-fw text-secondary me-1"></i><?= $o['jam_buka'] !== '' ? esc($o['jam_buka'] . '–' . $o['jam_tutup']) : '<span class="text-secondary">Jam buka belum diisi</span>' ?></li>
                        <li>
                            <i class="fas fa-crosshairs fa-fw text-secondary me-1"></i>
                            <?php if ($o['latitude'] !== null): ?>
                                <a href="https://www.google.com/maps/search/?api=1&query=<?= $o['latitude'] ?>,<?= $o['longitude'] ?>" target="_blank" rel="noopener"><?= number_format($o['latitude'], 6, '.', '') ?>, <?= number_format($o['longitude'], 6, '.', '') ?></a>
                                <?php if ($o['koordinat_dari_env']): ?><span class="badge text-bg-light border ms-1" title="Dibaca dari variabel Railway">env</span><?php endif; ?>
                            <?php else: ?>
                                <span class="text-danger">Titik peta belum diatur</span>
                            <?php endif; ?>
                        </li>
                    </ul>
                    <div class="row g-2 text-center outlet-stat">
                        <div class="col-4"><div class="border rounded py-1"><strong><?= (int) ($s['transaksi_bulan_ini'] ?? 0) ?></strong>nota bln ini</div></div>
                        <div class="col-4"><div class="border rounded py-1"><strong><?= (int) ($s['pesanan_aktif'] ?? 0) ?></strong>pesanan aktif</div></div>
                        <div class="col-4"><div class="border rounded py-1"><strong><?= (int) ($s['karyawan'] ?? 0) ?></strong>karyawan</div></div>
                        <div class="col-12"><div class="border rounded py-1"><strong><?= $rp($s['omzet_bulan_ini'] ?? 0) ?></strong>omzet bulan ini</div></div>
                    </div>
                </div>
                <?php if ($o['id_outlet'] !== null): ?>
                <div class="card-footer d-flex flex-wrap gap-2">
                    <a href="<?= base_url('outlet/edit/' . $o['id_outlet']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit me-1"></i> Ubah</a>
                    <?php if ($isOwner): ?>
                        <?php if (!$o['is_utama'] && $o['is_aktif']): ?>
                            <form action="<?= base_url('outlet/utama/' . $o['id_outlet']) ?>" method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <button class="btn btn-outline-secondary btn-sm"><i class="fas fa-star me-1"></i> Jadikan utama</button>
                            </form>
                        <?php endif; ?>
                        <?php if (!$o['is_utama']): ?>
                            <form action="<?= base_url('outlet/toggle/' . $o['id_outlet']) ?>" method="post" class="d-inline ms-auto">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm <?= $o['is_aktif'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"><?= $o['is_aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($pins !== []): ?>
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
(function () {
    const pins = <?= json_encode(array_map(static fn ($o) => ['nama' => $o['nama'], 'lat' => $o['latitude'], 'lng' => $o['longitude'], 'utama' => $o['is_utama'], 'aktif' => $o['is_aktif']], $pins), JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const map = L.map('outletMap', { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
    const bounds = [];
    pins.forEach(function (p) {
        const marker = L.circleMarker([p.lat, p.lng], {
            radius: p.utama ? 10 : 8, weight: 2, color: '#fff',
            fillColor: !p.aktif ? '#6c757d' : (p.utama ? '#0d6efd' : '#20c997'), fillOpacity: 1,
        }).addTo(map);
        const label = document.createElement('span');
        label.textContent = p.nama + (p.utama ? ' (utama)' : '') + (p.aktif ? '' : ' · nonaktif');
        marker.bindTooltip(label, { direction: 'top', offset: [0, -8] });
        bounds.push([p.lat, p.lng]);
    });
    if (bounds.length === 1) map.setView(bounds[0], 15); else map.fitBounds(bounds, { padding: [30, 30] });
})();
</script>
<?php endif; ?>
