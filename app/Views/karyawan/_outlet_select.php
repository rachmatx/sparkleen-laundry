<?php
/** @var int|null $selected */
$outletNames = \App\Libraries\Outlets::linked('tb_karyawan') ? \App\Libraries\Outlets::names(true) : [];
?>
<?php if ($outletNames !== []): ?>
<div class="mb-3">
    <label class="form-label fw-semibold" for="id_outlet">Penempatan cabang</label>
    <select class="form-select" name="id_outlet" id="id_outlet">
        <option value="">Outlet utama</option>
        <?php foreach ($outletNames as $id => $nama): ?>
            <option value="<?= (int) $id ?>" <?= (int) ($selected ?? 0) === (int) $id ? 'selected' : '' ?>><?= esc($nama) ?></option>
        <?php endforeach; ?>
    </select>
    <div class="form-text">Transaksi yang dibuat karyawan ini tercatat di cabang tersebut.</div>
</div>
<?php endif; ?>
