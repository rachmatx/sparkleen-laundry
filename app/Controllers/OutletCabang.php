<?php

namespace App\Controllers;

use App\Libraries\Outlets;
use App\Services\OutletService;

/**
 * Menu "Outlet & Cabang": data, jam buka, WhatsApp, dan titik peta outlet.
 * Pemilik: tambah cabang, aktif/nonaktif, outlet utama. Admin: ubah data & titik.
 */
class OutletCabang extends BaseController
{
    private function page(string $view, array $data)
    {
        $data += ['activeMenu' => 'outlet', 'isOwner' => session()->get('level') === 'pemilik'];
        return view('backend/template/header', $data) . view('backend/template/sidebar', $data)
            . view($view, $data) . view('backend/template/footer');
    }

    private function needsMigration()
    {
        if (Outlets::ready()) {
            return null;
        }
        return redirect()->to('/dashboard')->with('error', 'Fitur outlet & cabang butuh migrasi database. Jalankan "php spark migrate --all" (RUN_DATABASE_MIGRATIONS=1 di Railway), lalu buka lagi.');
    }

    public function index()
    {
        if ($redirect = $this->needsMigration()) {
            return $redirect;
        }
        return $this->page('outlet/index', ['title' => 'Outlet & Cabang', 'outlets' => Outlets::all(), 'stats' => OutletService::stats()]);
    }

    public function create()
    {
        if ($redirect = $this->needsMigration()) {
            return $redirect;
        }
        return $this->page('outlet/form', ['title' => 'Tambah Cabang', 'outlet' => null, 'errors' => session()->getFlashdata('errors') ?? [],
            'others' => Outlets::all()]);
    }

    public function store()
    {
        if ($redirect = $this->needsMigration()) {
            return $redirect;
        }
        $service = new OutletService();
        $data = $service->clean((array) $this->request->getPost());
        if ($data === null) {
            return redirect()->back()->withInput()->with('errors', $service->errors());
        }
        $service->create($data);
        return redirect()->to('/outlet')->with('success', 'Cabang ' . $data['nama'] . ' ditambahkan.');
    }

    public function edit($id)
    {
        if ($redirect = $this->needsMigration()) {
            return $redirect;
        }
        $outlet = Outlets::find((int) $id);
        if (!$outlet) {
            return redirect()->to('/outlet')->with('error', 'Outlet tidak ditemukan.');
        }
        return $this->page('outlet/form', ['title' => 'Ubah ' . $outlet['nama'], 'outlet' => $outlet, 'errors' => session()->getFlashdata('errors') ?? [],
            'others' => array_values(array_filter(Outlets::all(), static fn ($o) => $o['id_outlet'] !== $outlet['id_outlet']))]);
    }

    public function update($id)
    {
        if ($redirect = $this->needsMigration()) {
            return $redirect;
        }
        $id = (int) $id;
        if (!Outlets::find($id)) {
            return redirect()->to('/outlet')->with('error', 'Outlet tidak ditemukan.');
        }
        $service = new OutletService();
        $data = $service->clean((array) $this->request->getPost(), $id);
        if ($data === null) {
            return redirect()->back()->withInput()->with('errors', $service->errors());
        }
        $service->update($id, $data);
        return redirect()->to('/outlet')->with('success', 'Data ' . $data['nama'] . ' disimpan.' . ($data['latitude'] === null ? ' Titik peta masih kosong.' : ''));
    }

    public function toggle($id)
    {
        $error = (new OutletService())->toggle((int) $id);
        return redirect()->to('/outlet')->with($error ? 'error' : 'success', $error ?? 'Status outlet diperbarui.');
    }

    public function utama($id)
    {
        $error = (new OutletService())->makeMain((int) $id);
        return redirect()->to('/outlet')->with($error ? 'error' : 'success', $error ?? 'Outlet utama diperbarui. Aplikasi pelanggan menampilkan outlet ini lebih dulu.');
    }
}
