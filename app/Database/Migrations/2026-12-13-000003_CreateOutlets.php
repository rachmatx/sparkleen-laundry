<?php

namespace App\Database\Migrations;

use App\Libraries\Mobile\GeoPoint;
use CodeIgniter\Database\Migration;

/**
 * Outlet & cabang dikelola dari dashboard (menu "Outlet & Cabang").
 *
 * Outlet pertama (utama) diisi dari Config\Outlet (variabel outlet.* / outlet_* di Railway),
 * lalu transaksi dan permintaan jemput lama ditandai milik outlet utama.
 * Karyawan, transaksi, dan permintaan jemput mendapat id_outlet (boleh kosong = outlet utama).
 */
class CreateOutlets extends Migration
{
    private const LINKED = ['tb_karyawan', 'tb_transaksi', 'tb_permintaan_jemput'];

    public function up()
    {
        if (!$this->db->tableExists('tb_outlet')) {
            $this->forge->addField([
                'id_outlet' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'kode' => ['type' => 'VARCHAR', 'constraint' => 20],
                'nama' => ['type' => 'VARCHAR', 'constraint' => 100],
                'alamat' => ['type' => 'TEXT', 'null' => true],
                'no_wa' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'jam_buka' => ['type' => 'VARCHAR', 'constraint' => 5, 'null' => true],
                'jam_tutup' => ['type' => 'VARCHAR', 'constraint' => 5, 'null' => true],
                'latitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
                'longitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
                'is_utama' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'is_aktif' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id_outlet', true);
            $this->forge->addUniqueKey('kode');
            $this->forge->addKey(['is_aktif', 'is_utama']);
            $this->forge->createTable('tb_outlet', true, ['ENGINE' => 'InnoDB']);
        }

        foreach (self::LINKED as $table) {
            if ($this->db->tableExists($table) && !$this->db->fieldExists('id_outlet', $table)) {
                $this->forge->addColumn($table, ['id_outlet' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true]]);
                $this->db->query("ALTER TABLE {$table} ADD INDEX idx_{$table}_outlet (id_outlet)");
            }
        }

        if ($this->db->table('tb_outlet')->countAllResults() === 0) {
            $config = config('Outlet');
            $point = GeoPoint::of(trim((string) $config->latitude), trim((string) $config->longitude));
            $now = date('Y-m-d H:i:s');
            $this->db->table('tb_outlet')->insert([
                'kode' => 'PUSAT', 'nama' => trim($config->nama) !== '' ? trim($config->nama) : 'Sparkleen Laundry',
                'alamat' => trim($config->alamat) ?: null, 'no_wa' => trim($config->noWa) ?: null,
                'jam_buka' => trim($config->jamBuka) ?: null, 'jam_tutup' => trim($config->jamTutup) ?: null,
                'latitude' => $point['latitude'] ?? null, 'longitude' => $point['longitude'] ?? null,
                'is_utama' => 1, 'is_aktif' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $main = (int) $this->db->insertID();
            foreach (['tb_transaksi', 'tb_permintaan_jemput'] as $table) {
                if ($this->db->tableExists($table)) {
                    $this->db->query("UPDATE {$table} SET id_outlet = ? WHERE id_outlet IS NULL", [$main]);
                }
            }
        }
        $this->db->resetDataCache();
    }

    public function down()
    {
        foreach (self::LINKED as $table) {
            if ($this->db->tableExists($table) && $this->db->fieldExists('id_outlet', $table)) {
                $this->db->query("ALTER TABLE {$table} DROP INDEX idx_{$table}_outlet");
                $this->forge->dropColumn($table, 'id_outlet');
            }
        }
        $this->forge->dropTable('tb_outlet', true);
        $this->db->resetDataCache();
    }
}
