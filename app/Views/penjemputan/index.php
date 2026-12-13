<?php
$labels = ['menunggu' => 'Menunggu', 'diproses' => 'Jemput diproses', 'dikonfirmasi' => 'Cucian diterima', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'];
$badge = ['menunggu' => 'text-bg-warning', 'diproses' => 'text-bg-info', 'dikonfirmasi' => 'text-bg-success', 'ditolak' => 'text-bg-danger', 'dibatalkan' => 'text-bg-secondary'];
$slotTimes = ['pagi' => '08.00', 'siang' => '12.00', 'sore' => '15.00'];
$bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$hariIni = new DateTimeImmutable('today');
?>
<div class="row">
    <div class="col-12">
        <div class="card card-outline card-primary shadow-sm border-0">
            <div class="card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <h3 class="card-title m-0">Daftar Permintaan Jemput</h3>
                <div class="d-flex flex-column flex-md-row gap-2 justify-content-md-end align-items-md-center ms-auto">
                    <small class="text-muted text-nowrap align-self-md-center"><?= (int) $counts['aktif'] ?> perlu ditindaklanjuti · <?= (int) $counts['hari_ini'] ?> jadwal hari ini</small>
                    <form method="get" action="<?= site_url('penjemputan') ?>" class="m-0">
                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Status penjemputan">
                            <?php foreach (['aktif' => 'Perlu ditindaklanjuti'] + $labels + ['semua' => 'Semua status'] as $value => $label): ?>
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
                            <i class="fas fa-<?= $color === 'success' ? 'check-circle' : 'exclamation-circle' ?> me-1"></i> <?= esc($message) ?>
                        </div>
                    <?php endif ?>
                <?php endforeach ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="50px">No</th>
                                <th>Jadwal Jemput</th>
                                <th>Pelanggan</th>
                                <th>Alamat Jemput</th>
                                <th>Layanan</th>
                                <th class="text-center">Status</th>
                                <th width="140px" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$rows): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">
                                    <i class="fas fa-truck fa-2x d-block mb-2 opacity-25"></i>
                                    Belum ada permintaan penjemputan pada status ini.
                                    <?php if ($status !== 'semua'): ?>
                                        <div class="mt-2"><a href="<?= site_url('penjemputan') ?>?status=semua" class="btn btn-outline-primary btn-sm">Lihat semua status</a></div>
                                    <?php endif ?>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php $no = ($page - 1) * 20 + 1; foreach ($rows as $row):
                                $tgl = new DateTimeImmutable(date('Y-m-d', strtotime($row['tgl_jemput'])));
                                $selisihHari = (int) $hariIni->diff($tgl)->format('%r%a');
                                $aktif = in_array($row['status'], ['menunggu', 'diproses'], true);
                                $waNumber = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $row['no_telp']));
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="text-nowrap">
                                    <?= esc($tgl->format('j') . ' ' . $bulan[(int) $tgl->format('n')] . ' ' . $tgl->format('Y')) ?><br>
                                    <small class="text-muted"><?= esc(ucfirst($row['slot_jemput'])) ?> <?= esc($slotTimes[$row['slot_jemput']] ?? '') ?> WIB</small>
                                    <?php if ($aktif && $selisihHari < 0): ?>
                                        <br><small class="text-danger fw-semibold">Terlambat <?= abs($selisihHari) ?> hari</small>
                                    <?php elseif ($selisihHari === 0): ?>
                                        <br><small class="text-primary fw-semibold">Hari ini</small>
                                    <?php elseif ($selisihHari === 1): ?>
                                        <br><small class="fw-semibold">Besok</small>
                                    <?php endif ?>
                                </td>
                                <td>
                                    <?= esc($row['nama_pelanggan']) ?><br>
                                    <small><a href="https://wa.me/<?= esc($waNumber) ?>" target="_blank" rel="noopener" class="text-decoration-none"><i class="fab fa-whatsapp text-success me-1"></i><?= esc($row['no_telp']) ?></a></small>
                                </td>
                                <td>
                                    <?= nl2br(esc($row['alamat_jemput'])) ?>
                                    <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($row['alamat_jemput']) ?>" target="_blank" rel="noopener" class="text-decoration-none ms-1" title="Buka peta"><i class="fas fa-map-marker-alt"></i></a>
                                    <?php if (!empty($row['patokan_jemput'])): ?><br><small class="text-muted">Patokan: <?= esc($row['patokan_jemput']) ?></small><?php endif ?>
                                    <?php if ($row['catatan']): ?><br><small class="text-muted">Catatan: <?= esc($row['catatan']) ?></small><?php endif ?>
                                    <?php if ($row['alasan_penolakan']): ?><br><small class="text-danger">Alasan: <?= esc($row['alasan_penolakan']) ?></small><?php endif ?>
                                </td>
                                <td>
                                    <?= esc($row['nama_layanan']) ?><br>
                                    <small class="text-muted">Perkiraan <?= esc(number_format((float) $row['berat_perkiraan'], 2, ',', '.')) ?> kg · Rp <?= number_format((int) $row['estimasi_harga'], 0, ',', '.') ?></small>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $badge[$row['status']] ?? 'text-bg-secondary' ?>"><?= esc($labels[$row['status']] ?? $row['status']) ?></span>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <?php if ($canEdit && $row['status'] === 'menunggu'): ?>
                                        <form method="post" action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/proses') ?>" data-confirm="Proses penjemputan untuk <?= esc($row['nama_pelanggan']) ?>?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary" title="Proses Jemput"><i class="fas fa-truck"></i></button>
                                        </form>
                                        <?php endif ?>
                                        <?php if ($canEdit && $row['status'] === 'diproses'): ?>
                                        <button type="button" class="btn btn-success" title="Terima Cucian"
                                                data-bs-toggle="modal" data-bs-target="#modalTerima"
                                                data-action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/konfirmasi') ?>"
                                                data-nama="<?= esc($row['nama_pelanggan']) ?>"
                                                data-perkiraan="<?= esc(number_format((float) $row['berat_perkiraan'], 2, ',', '.')) ?>">
                                            <i class="fas fa-receipt"></i>
                                        </button>
                                        <?php endif ?>
                                        <?php if ($row['id_transaksi']): ?>
                                        <a href="<?= site_url('transaksi/detail/' . (int) $row['id_transaksi']) ?>" class="btn btn-info text-white" title="Lihat Transaksi"><i class="fas fa-eye"></i></a>
                                        <?php endif ?>
                                        <?php if ($canEdit && $aktif): ?>
                                        <button type="button" class="btn btn-danger" title="Tolak Permintaan"
                                                data-bs-toggle="modal" data-bs-target="#modalTolak"
                                                data-action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/tolak') ?>"
                                                data-nama="<?= esc($row['nama_pelanggan']) ?>">
                                            <i class="fas fa-times"></i>
                                        </button>
                                        <?php endif ?>
                                    </div>
                                    <?php if (!$canEdit && $aktif): ?><small class="text-muted d-block mt-1">Hanya lihat</small><?php endif ?>
                                </td>
                            </tr>
                            <?php else: ?>
                            <?php $no = ($page - 1) * 20 + 1; foreach ($rows as $row):
                                $tgl = new DateTimeImmutable(date('Y-m-d', strtotime($row['tgl_jemput'])));
                                $selisihHari = (int) $hariIni->diff($tgl)->format('%r%a');
                                $aktif = in_array($row['status'], ['menunggu', 'diproses'], true);
                                $waNumber = preg_replace('/^0/', '62', preg_replace('/[^0-9]/', '', $row['no_telp']));
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="text-nowrap">
                                    <?= esc($tgl->format('j') . ' ' . $bulan[(int) $tgl->format('n')] . ' ' . $tgl->format('Y')) ?><br>
                                    <small class="text-muted"><?= esc(ucfirst($row['slot_jemput'])) ?> <?= esc($slotTimes[$row['slot_jemput']] ?? '') ?> WIB</small>
                                    <?php if ($aktif && $selisihHari < 0): ?>
                                        <br><small class="text-danger fw-semibold">Terlambat <?= abs($selisihHari) ?> hari</small>
                                    <?php elseif ($selisihHari === 0): ?>
                                        <br><small class="text-primary fw-semibold">Hari ini</small>
                                    <?php elseif ($selisihHari === 1): ?>
                                        <br><small class="fw-semibold">Besok</small>
                                    <?php endif ?>
                                </td>
                                <td>
                                    <?= esc($row['nama_pelanggan']) ?><br>
                                    <small><a href="https://wa.me/<?= esc($waNumber) ?>" target="_blank" rel="noopener" class="text-decoration-none"><i class="fab fa-whatsapp text-success me-1"></i><?= esc($row['no_telp']) ?></a></small>
                                </td>
                                <td>
                                    <?= nl2br(esc($row['alamat_jemput'])) ?>
                                    <a href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($row['alamat_jemput']) ?>" target="_blank" rel="noopener" class="text-decoration-none ms-1" title="Buka peta"><i class="fas fa-map-marker-alt"></i></a>
                                    <?php if (!empty($row['patokan_jemput'])): ?><br><small class="text-muted">Patokan: <?= esc($row['patokan_jemput']) ?></small><?php endif ?>
                                    <?php if ($row['catatan']): ?><br><small class="text-muted">Catatan: <?= esc($row['catatan']) ?></small><?php endif ?>
                                    <?php if ($row['alasan_penolakan']): ?><br><small class="text-danger">Alasan: <?= esc($row['alasan_penolakan']) ?></small><?php endif ?>
                                </td>
                                <td>
                                    <?= esc($row['nama_layanan']) ?><br>
                                    <small class="text-muted">Perkiraan <?= esc(number_format((float) $row['berat_perkiraan'], 2, ',', '.')) ?> kg · Rp <?= number_format((int) $row['estimasi_harga'], 0, ',', '.') ?></small>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $badge[$row['status']] ?? 'text-bg-secondary' ?>"><?= esc($labels[$row['status']] ?? $row['status']) ?></span>
                                </td>
                                <td>
                                    <?php if ($canEdit && $row['status'] === 'menunggu'): ?>
                                        <form method="post" action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/proses') ?>" data-confirm="Proses penjemputan untuk <?= esc($row['nama_pelanggan']) ?>?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-truck me-1"></i> Proses Jemput</button>
                                        </form>
                                    <?php endif ?>
                                    <?php if ($canEdit && $row['status'] === 'diproses'): ?>
                                        <form method="post" action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/konfirmasi') ?>" data-confirm="Terima cucian <?= esc($row['nama_pelanggan']) ?> dan buat nota sekarang?">
                                            <?= csrf_field() ?>
                                            <div class="input-group input-group-sm mb-1">
                                                <input type="number" name="berat_aktual" class="form-control" min="0.1" max="100" step="0.01" inputmode="decimal" placeholder="Berat aktual (kg)" aria-label="Berat aktual diterima dalam kg" required>
                                                <button type="submit" class="btn btn-success"><i class="fas fa-receipt me-1"></i> Terima</button>
                                            </div>
                                            <small class="text-muted">Biaya akhir memakai berat aktual ini.</small>
                                        </form>
                                    <?php endif ?>
                                    <?php if ($canEdit && $aktif): ?>
                                        <details class="mt-1">
                                            <summary class="text-danger small">Tolak permintaan</summary>
                                            <form method="post" action="<?= site_url('penjemputan/' . (int) $row['id_permintaan'] . '/tolak') ?>" class="mt-2" data-confirm="Tolak permintaan penjemputan ini? Alasan akan terlihat oleh pelanggan.">
                                                <?= csrf_field() ?>
                                                <textarea name="alasan_penolakan" class="form-control form-control-sm mb-1" rows="2" minlength="3" maxlength="255" placeholder="Alasan untuk pelanggan" required></textarea>
                                                <button type="submit" class="btn btn-outline-danger btn-sm w-100">Konfirmasi Penolakan</button>
                                            </form>
                                        </details>
                                    <?php endif ?>
                                    <?php if ($row['id_transaksi']): ?>
                                        <a href="<?= site_url('transaksi/detail/' . (int) $row['id_transaksi']) ?>" class="btn btn-outline-primary btn-sm w-100 mt-1"><i class="fas fa-eye me-1"></i> Transaksi #<?= (int) $row['id_transaksi'] ?></a>
                                    <?php endif ?>
                                    <?php if (!$canEdit && $aktif): ?><small class="text-muted d-block text-center">Hanya lihat</small><?php endif ?>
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
                <div><span class="text-muted small">Halaman <strong><?= $page ?></strong> dari <?= $lastPage ?> · <?= (int) $total ?> permintaan</span></div>
                <div class="btn-group">
                    <?php if ($page > 1): ?>
                        <a href="<?= site_url('penjemputan') . '?' . http_build_query(['status' => $status, 'page' => $page - 1]) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-chevron-left me-1"></i> Sebelumnya</a>
                    <?php endif ?>
                    <?php if ($page < $lastPage): ?>
                        <a href="<?= site_url('penjemputan') . '?' . http_build_query(['status' => $status, 'page' => $page + 1]) ?>" class="btn btn-outline-primary btn-sm">Berikutnya <i class="fas fa-chevron-right ms-1"></i></a>
                    <?php endif ?>
                </div>
            </div>
            <?php endif ?>
        </div>
    
    <!-- Modal Terima Cucian -->
    <div class="modal fade" id="modalTerima" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" id="formTerima" class="modal-content">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-receipt me-2 text-success"></i>Terima Cucian</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Cucian <strong id="terimaNama"></strong> sudah diterima di outlet? Nota akan dibuat dari berat aktual di bawah ini.</p>
                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="beratAktual">Berat Aktual (kg) <span class="text-danger">*</span></label>
                        <input type="number" id="beratAktual" name="berat_aktual" class="form-control" min="0.1" max="100" step="0.01" inputmode="decimal" required>
                        <div class="form-text">Perkiraan dari pelanggan: <span id="terimaPerkiraan"></span> kg. Biaya akhir memakai berat aktual dan harga layanan saat ini.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i> Terima &amp; Buat Nota</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Tolak Permintaan -->
    <div class="modal fade" id="modalTolak" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="post" id="formTolak" class="modal-content">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-times me-2 text-danger"></i>Tolak Permintaan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Tolak permintaan penjemputan <strong id="tolakNama"></strong>? Alasan di bawah akan terlihat oleh pelanggan di aplikasi.</p>
                    <div class="mb-2">
                        <label class="form-label fw-semibold" for="alasanPenolakan">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea id="alasanPenolakan" name="alasan_penolakan" class="form-control" rows="3" minlength="3" maxlength="255" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-times me-1"></i> Tolak Permintaan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    document.getElementById('modalTerima').addEventListener('show.bs.modal', function (e) {
        const btn = e.relatedTarget;
        document.getElementById('formTerima').action = btn.dataset.action;
        document.getElementById('terimaNama').textContent = btn.dataset.nama;
        document.getElementById('terimaPerkiraan').textContent = btn.dataset.perkiraan;
    });
    document.getElementById('modalTolak').addEventListener('show.bs.modal', function (e) {
        const btn = e.relatedTarget;
        document.getElementById('formTolak').action = btn.dataset.action;
        document.getElementById('tolakNama').textContent = btn.dataset.nama;
    });
    </script>
</div>
</div>
