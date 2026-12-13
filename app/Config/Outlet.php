<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Outlet extends BaseConfig
{
    public string $nama = 'Sparkleen Laundry';
    public string $noWa = '';
    public string $alamat = '';
    public string $jamBuka = '';
    public string $jamTutup = '';
    /** Titik outlet (WGS84) untuk peta & ongkir di aplikasi, mis. outlet.latitude = -6.402484 di .env. */
    public string $latitude = '';
    public string $longitude = '';
}
