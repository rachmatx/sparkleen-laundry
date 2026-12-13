<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Titik peta opsional untuk alamat pelanggan dan snapshot-nya di permintaan jemput.
 * Lihat sparkleen-app docs/customer-location-pin.md.
 */
class AddCoordinatesToAddressesAndPickups extends Migration
{
    private const TABLES = ['tb_alamat_pelanggan', 'tb_permintaan_jemput'];

    public function up()
    {
        $fields = [
            'latitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
            'longitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
        ];
        foreach (self::TABLES as $table) {
            if (!$this->db->fieldExists('latitude', $table)) {
                $this->forge->addColumn($table, $fields);
            }
        }
        // Pindahkan titik yang selama ini disimpan app sebagai tautan di patokan.
        foreach (['tb_alamat_pelanggan' => 'patokan', 'tb_permintaan_jemput' => 'patokan_jemput'] as $table => $landmark) {
            $this->db->query("UPDATE {$table}
                SET latitude = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX({$landmark}, 'maps.google.com/?q=', -1), ',', 1) AS DECIMAL(9,6)),
                    longitude = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX({$landmark}, 'maps.google.com/?q=', -1), ',', -1) AS DECIMAL(9,6))
                WHERE latitude IS NULL AND {$landmark} REGEXP 'Peta: https://maps\\\\.google\\\\.com/\\\\?q=-?[0-9]{1,2}(\\\\.[0-9]+)?,-?[0-9]{1,3}(\\\\.[0-9]+)?\\\\s*$'");
        }
        $this->db->resetDataCache();
    }

    public function down()
    {
        foreach (self::TABLES as $table) {
            if ($this->db->fieldExists('latitude', $table)) {
                $this->forge->dropColumn($table, ['latitude', 'longitude']);
            }
        }
        $this->db->resetDataCache();
    }
}
