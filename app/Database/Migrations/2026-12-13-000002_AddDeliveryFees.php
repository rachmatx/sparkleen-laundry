<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ongkir antar jemput per km (sparkleen-app docs/delivery-fee.md).
 * Ongkir masuk ke grand_total transaksi supaya cukup satu tagihan.
 */
class AddDeliveryFees extends Migration
{
    public function up()
    {
        if (!$this->db->fieldExists('jenis_antar', 'tb_permintaan_jemput')) {
            $this->forge->addColumn('tb_permintaan_jemput', [
                'jenis_antar' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'jemput'],
                'jarak_km' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
                'ongkir' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            ]);
        }
        if (!$this->db->fieldExists('ongkir', 'tb_transaksi')) {
            $this->forge->addColumn('tb_transaksi', ['ongkir' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00, 'after' => 'diskon']]);
        }
        if (!$this->db->tableExists('tb_pengantaran')) {
            $this->forge->addField([
                'id_pengantaran' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'id_transaksi' => ['type' => 'INT', 'unsigned' => true],
                'id_pelanggan' => ['type' => 'INT', 'unsigned' => true],
                // Hanya satu pengantaran aktif per transaksi; NULL setelah ditolak/dibatalkan.
                'active_transaksi_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'id_permintaan' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'jenis_antar' => ['type' => 'VARCHAR', 'constraint' => 20],
                'alamat' => ['type' => 'VARCHAR', 'constraint' => 1000],
                'patokan' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'latitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
                'longitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
                'jarak_km' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => true],
                // ongkir: yang tampil ke pelanggan; ongkir_ditagih: bagian yang ditambahkan ke grand_total karena pengantaran ini.
                'ongkir' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'ongkir_ditagih' => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'menunggu'],
                'alasan_penolakan' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'id_karyawan' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
                'updated_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addKey('id_pengantaran', true);
            $this->forge->addKey('id_transaksi');
            $this->forge->addKey(['status', 'id_pengantaran']);
            $this->forge->addUniqueKey('active_transaksi_id');
            $this->forge->createTable('tb_pengantaran', false, ['ENGINE' => 'InnoDB']);
        }
        $this->db->resetDataCache();
    }

    public function down()
    {
        $this->forge->dropTable('tb_pengantaran', true);
        if ($this->db->fieldExists('ongkir', 'tb_transaksi')) {
            $this->forge->dropColumn('tb_transaksi', 'ongkir');
        }
        if ($this->db->fieldExists('jenis_antar', 'tb_permintaan_jemput')) {
            $this->forge->dropColumn('tb_permintaan_jemput', ['jenis_antar', 'jarak_km', 'ongkir']);
        }
        $this->db->resetDataCache();
    }
}
