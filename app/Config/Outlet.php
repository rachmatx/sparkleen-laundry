<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Data outlet cadangan dari environment.
 *
 * Sejak migration 2026-12-13-000003 data outlet & cabang disimpan di tabel tb_outlet
 * dan diubah dari menu "Outlet & Cabang". Nilai di sini hanya dipakai sebagai isian
 * awal migration dan cadangan per kolom bila kolom di tabel masih kosong.
 *
 * Nama variabel yang dibaca: outlet.latitude, outlet_latitude, atau OUTLET_LATITUDE.
 * Catatan Railway: nama bertitik (outlet.latitude) bisa hilang bila container dijalankan
 * lewat /bin/sh (dash membuang variabel bertitik), jadi pakai OUTLET_LATITUDE.
 */
class Outlet extends BaseConfig
{
    public string $nama = 'Sparkleen Laundry';
    public string $noWa = '';
    public string $alamat = '';
    public string $jamBuka = '';
    public string $jamTutup = '';
    /** Titik outlet (WGS84), mis. OUTLET_LATITUDE=-6.402484. */
    public string $latitude = '';
    public string $longitude = '';

    private const UPPER = ['nama' => 'OUTLET_NAMA', 'noWa' => 'OUTLET_NO_WA', 'alamat' => 'OUTLET_ALAMAT',
        'jamBuka' => 'OUTLET_JAM_BUKA', 'jamTutup' => 'OUTLET_JAM_TUTUP', 'latitude' => 'OUTLET_LATITUDE', 'longitude' => 'OUTLET_LONGITUDE'];

    public function __construct()
    {
        parent::__construct();
        foreach (self::UPPER as $property => $name) {
            $value = getenv($name);
            if (is_string($value) && trim($value) !== '' && (trim($this->{$property}) === '' || ($property === 'nama' && $this->nama === 'Sparkleen Laundry'))) {
                $this->{$property} = trim($value);
            }
        }
    }
}
