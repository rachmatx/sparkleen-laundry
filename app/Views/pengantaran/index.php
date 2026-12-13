<?php
use App\Libraries\Mobile\DeliveryFee;
use App\Libraries\Mobile\GeoPoint;
use App\Services\DeliveryService;

$badge = ['menunggu' => 'text-bg-warning', 'dijadwalkan' => 'text-bg-info', 'diantar' => 'text-bg-primary', 'selesai' => 'text-bg-success', 'ditolak' => 'text-bg-danger', 'dibatalkan' => 'text-bg-secondary'];
$next = ['dijadwalkan' => ['kirim', 'Mulai antar', 'fa-shipping-fast', 'btn-primary'], 'diantar' => ['selesai', 'Sudah diterima', 'fa-check', 'btn-success']];
?>
<div class="row">
    <div class="col-12">
        <div class="card card-outline card-primary shadow-sm border-0">
            <div class="card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h3 class="card-title m-0">Antrean Pengantaran</h3>
                <div class="d-flex flex-column flex-md-row gap-2 justify-content-md-end align-items-md-center ms-auto">
                    <small class="text-muted text-nowrap align-self-md-center"><?= (int) $counts['aktif'] ?> perlu diantar</small>
                    <form method="get" action="<?= site_url('pengantaran') ?>" class="m-0">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Status pengantaran">
                            <?php foreach (['aktif' => 'Perlu ditindaklanjuti'] + DeliveryService::LABELS + ['semua' => 'Semua status'] as $value => $label): ?>
                                <option value="<?= esc($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach ?>
                        </select>
                        <noscript><button class="btn btn-outline-primary btn-sm mt-2" type="submit">Tampilkan</button></noscript>
                    </form>
                </div>
            </div>
            <div class="card-body p-0">
                <?php foreach (['success' => 'success', 'error' => 'danger'] as $key => $color): ?>
                    <?php if ($message = session()->getFlashdata($key)): ?>
                        <div class="alert alert-<?= $color ?> alert-dismissible m-3 mb-0">
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            <?= esc($message) ?>
                        </div>
                    <?php endif ?>
                <?php endforeach ?>
                <?php if (!$ready): ?>
                    <div class="alert alert-warning m-3">Fitur antar belum aktif: jalankan migration database terbaru (<code>RUN_DATABASE_MIGRATIONS=1</code>) lalu muat ulang halaman ini.</div>
                <?php endif ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="50px">No</th>
                                <th>Nota</th>
                                <th>Pelanggan</th>
                                <th>Alamat Antar</th>
                                <th>Ongkir</th>
                                <th class="text-center">Status</th>
                                <th width="200px" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$rows): ?>
                            <tr><td colspan="7" class="text-center text-muted py-5"><i class="fas fa-shipping-fast fa-2x d-block mb-2 opacity-25"></i>Belum ada pengantaran pada status ini.</td></tr>
                            <?php else: ?>
                            <?php $no = ($page - 1) * 20 + 1; foreach ($rows as $row):
                                $waNumber = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $row['no_telp']));
                                $titik = GeoPoint::fromRow($row, 'patokan');
                                $patokan = GeoPoint::stripLandmark($row['patokan'] ?? '');
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="text-nowrap">
                                    <a href="<?= site_url('transaksi/detail/' . (int) $row['id_transaksi']) ?>" class="text-decoration-none"><code><?= esc($row['no_nota']) ?></code></a><br>
                                    <small class="text-muted">Cucian: <?= esc(ucfirst((string) $row['status_cucian'])) ?> · Bayar: <?= esc((string) $row['status_pembayaran']) ?></small><br>
                                    <span class="badge text-bg-light border"><?= esc(DeliveryFee::LABELS[$row['jenis_antar']] ?? $row['jenis_antar']) ?></span>
                                </td>
                                <td>
                                    <?= esc($row['nama_pelanggan']) ?><br>
                                    <small><a href="https://wa.me/<?= esc($waNumber) ?>" target="_blank" rel="noopener" class="text-decoration-none"><i class="fab fa-whatsapp text-success me-1"></i><?= esc($row['no_telp']) ?></a></small>
                                </td>
                                <td>
                                    <?= nl2br(esc($row['alamat'])) ?>
                                    <?php if ($titik): ?>
                                        <br><a href="<?= esc(GeoPoint::mapsUrl($titik), 'attr') ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm mt-1"><i class="fas fa-map-marker-alt me-1"></i> Buka di Google Maps</a>
                                    <?php else: ?>
                                        <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($row['alamat']) ?>" target="_blank" rel="noopener" class="text-decoration-none ms-1" title="Cari alamat di peta"><i class="fas fa-map-marker-alt"></i></a>
                                    <?php endif ?>
                                    <?php if ($patokan !== ''): ?><br><small class="text-muted">Patokan: <?= esc($patokan) ?></small><?php endif ?>
                                    <?php if ($row['alasan_penolakan']): ?><br><small class="text-danger">Alasan: <?= esc($row['alasan_penolakan']) ?></small><?php endif ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php if ($row['ongkir'] === null): ?>
                                        <span class="text-muted">Belum ditentukan</span>
                                    <?php else: ?>
                                        Rp <?= number_format((int) $row['ongkir'], 0, ',', '.') ?>
                                        <?php if ($row['jarak_km'] !== null): ?><br><small class="text-muted"><?= DeliveryFee::billedKm((float) $row['jarak_km']) ?> km (<?= esc(number_format((float) $row['jarak_km'], 1, ',', '.')) ?> km)</small><?php endif ?>
                                    <?php endif ?>
                                </td>
                                <td class="text-center"><span class="badge <?= $badge[$row['status']] ?? 'text-bg-secondary' ?>"><?= esc(DeliveryService::LABELS[$row['status']] ?? $row['status']) ?></span></td>
                                <td>
                                    <?php if ($canEdit && $row['status'] === 'menunggu'): ?>
                                        <form method="post" action="<?= site_url('pengantaran/' . (int) $row['id_pengantaran'] . '/jadwalkan') ?>">
                                            <?= csrf_field() ?>
                                            <?php if ($row['ongkir'] === null): ?>
                                                <div class="input-group input-group-sm mb-1">
                                                    <span class="input-group-text">Rp</span>
                                                    <input type="text" name="ongkir" class="form-control" inputmode="numeric" pattern="[0-9.]*" placeholder="Ongkir" aria-label="Ongkir antar" required>
                                                </div>
                                            <?php endif ?>
                                            <button type="submit" class="btn btn-info btn-sm w-100 text-white"><i class="fas fa-calendar-check me-1"></i> Jadwalkan</button>
                                        </form>
                                    <?php elseif ($canEdit && isset($next[$row['status']])): [$act, $label, $icon, $cls] = $next[$row['status']]; ?>
                                        <form method="post" action="<?= site_url('pengantaran/' . (int) $row['id_pengantaran'] . '/' . $act) ?>">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn <?= $cls ?> btn-sm w-100"><i class="fas <?= $icon ?> me-1"></i> <?= $label ?></button>
                                        </form>
                                    <?php endif ?>
                                    <?php if ($canEdit && in_array($row['status'], ['menunggu', 'dijadwalkan'], true)): ?>
                                        <details class="mt-1">
                                            <summary class="text-danger small">Tolak pengantaran</summary>
                                            <form method="post" action="<?= site_url('pengantaran/' . (int) $row['id_pengantaran'] . '/tolak') ?>" class="mt-2" data-confirm="Tolak pengantaran ini? Ongkir yang belum dibayar akan dikurangi dari nota.">
                                                <?= csrf_field() ?>
                                                <textarea name="alasan_penolakan" class="form-control form-control-sm mb-1" rows="2" minlength="3" maxlength="255" placeholder="Alasan untuk pelanggan" required></textarea>
                                                <button type="submit" class="btn btn-outline-danger btn-sm w-100">Konfirmasi Penolakan</button>
                                            </form>
                                        </details>
                                    <?php endif ?>
                                    <?php if ($row['status'] === 'selesai' && $row['status_cucian'] !== 'diambil'): ?>
                                        <small class="text-muted d-block mt-1">Tandai nota sebagai <em>Diambil</em> di halaman transaksi.</small>
                                    <?php endif ?>
                                    <?php if (!$canEdit && in_array($row['status'], DeliveryService::ACTIVE, true)): ?><small class="text-muted d-block text-center">Hanya lihat</small><?php endif ?>
                                </td>
                            </tr>
                            <?php endforeach ?>
                            <?php endif ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($lastPage > 1): ?>
            <div class="card-footer d-flex justify-content-between align-items-center bg-transparent border-top">
                <div><span class="text-muted small">Halaman <strong><?= $page ?></strong> dari <?= $lastPage ?> · <?= (int) $total ?> pengantaran</span></div>
                <div class="btn-group">
                    <?php if ($page > 1): ?><a href="<?= site_url('pengantaran') . '?' . http_build_query(['status' => $status, 'page' => $page - 1]) ?>" class="btn btn-outline-secondary btn-sm">Sebelumnya</a><?php endif ?>
                    <?php if ($page < $lastPage): ?><a href="<?= site_url('pengantaran') . '?' . http_build_query(['status' => $status, 'page' => $page + 1]) ?>" class="btn btn-outline-primary btn-sm">Berikutnya</a><?php endif ?>
                </div>
            </div>
            <?php endif ?>
        </div>
    </div>
</div>
