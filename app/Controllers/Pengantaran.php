<?php

namespace App\Controllers;

use App\Libraries\Mobile\ApiProblem;
use App\Services\DeliveryService;

/** Antrean pengantaran cucian ke pelanggan (Jemput + antar / Antar saja). */
class Pengantaran extends BaseController
{
    public function index()
    {
        $data = ['title' => 'Antrean Pengantaran', 'activeMenu' => 'pengantaran', 'ready' => DeliveryService::ready(),
            'canEdit' => in_array(session()->get('level'), ['admin', 'kasir'], true)];
        $status = $this->request->getGet('status') ?? 'aktif';
        if (!in_array($status, ['aktif', 'menunggu', 'dijadwalkan', 'diantar', 'selesai', 'ditolak', 'semua'], true)) $status = 'aktif';
        $page = max(1, min(1000000, (int) ($this->request->getGet('page') ?? 1)));
        $data += ['status' => $status, 'page' => $page, 'rows' => [], 'total' => 0, 'lastPage' => 1, 'counts' => ['aktif' => 0]];
        if ($data['ready']) {
            $db = db_connect();
            $query = $db->table('tb_pengantaran d')
                ->select('d.*, p.nama_pelanggan, p.no_telp, t.no_nota, t.grand_total, st.nama_status as status_cucian, sp.nama_status as status_pembayaran')
                ->join('tb_pelanggan p', 'p.id_pelanggan = d.id_pelanggan')
                ->join('tb_transaksi t', 't.id_transaksi = d.id_transaksi')
                ->join('tb_master_status_transaksi st', 'st.id = t.id_status_transaksi', 'left')
                ->join('tb_master_status_pembayaran sp', 'sp.id = t.id_status_pembayaran', 'left');
            if ($status === 'aktif') $query->whereIn('d.status', DeliveryService::ACTIVE);
            elseif ($status !== 'semua') $query->where('d.status', $status);
            $total = (clone $query)->countAllResults();
            $data['rows'] = $query->orderBy('d.id_pengantaran', 'ASC')->get(20, ($page - 1) * 20)->getResultArray();
            $data['total'] = $total;
            $data['lastPage'] = max(1, (int) ceil($total / 20));
            $data['counts']['aktif'] = $db->table('tb_pengantaran')->whereIn('status', DeliveryService::ACTIVE)->countAllResults();
        }
        return view('backend/template/header', $data) . view('backend/template/sidebar', $data)
            . view('pengantaran/index', $data) . view('backend/template/footer');
    }

    public function update($id, $action)
    {
        try {
            $note = (new DeliveryService())->act((int) $id, (int) session()->get('id_karyawan'), (string) $action, [
                'ongkir' => Penjemputan::rupiah($this->request->getPost('ongkir')),
                'alasan_penolakan' => $this->request->getPost('alasan_penolakan'),
            ]);
            $redirect = redirect()->to('/pengantaran')->with('success', 'Pengantaran berhasil diperbarui.');
            return $note ? $redirect->with('error', $note) : $redirect;
        } catch (ApiProblem $error) {
            $message = $error->getMessage();
            foreach ($error->fields as $messages) $message .= ' ' . implode(' ', $messages);
            return redirect()->to('/pengantaran')->with('error', $message);
        } catch (\Throwable $error) {
            log_message('error', 'Delivery queue failure: {type}', ['type' => get_class($error)]);
            return redirect()->to('/pengantaran')->with('error', 'Pengantaran belum diperbarui. Silakan coba lagi.');
        }
    }
}
