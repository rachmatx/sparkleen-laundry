<?php

// app/Models/MKaryawan.php

namespace App\Models;

use CodeIgniter\Model;

class MKaryawan extends Model
{
    protected $table      = 'tb_karyawan';
    protected $primaryKey = 'id_karyawan';

    protected $allowedFields = [
        'nama_karyawan', 'username', 'password',
        'id_level', 'no_telp', 'email', 'gaji_pokok', 'is_aktif', 'id_outlet',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    // Validasi bawaan model
    protected $validationRules = [
        'id_karyawan'   => 'permit_empty',
        'nama_karyawan' => 'required|max_length[100]',
        'username'      => 'required|max_length[50]|is_unique[tb_karyawan.username,id_karyawan,{id_karyawan}]',
        'no_telp'       => 'required|max_length[20]|is_unique[tb_karyawan.no_telp,id_karyawan,{id_karyawan}]',
        'email'         => 'permit_empty|valid_email|max_length[100]|is_unique[tb_karyawan.email,id_karyawan,{id_karyawan}]',
        'id_level'      => 'required|is_not_unique[tb_master_level_karyawan.id]',
    ];

    protected $validationMessages = [
        'username' => [
            'is_unique' => 'Username ini sudah digunakan oleh karyawan lain.',
        ],
        'no_telp' => [
            'is_unique' => 'Nomor telepon ini sudah terdaftar pada karyawan lain.',
        ],
        'email' => [
            'valid_email' => 'Format email tidak valid.',
            'is_unique'   => 'Email ini sudah digunakan oleh karyawan lain.',
        ],
    ];

    protected $skipValidation = false;

    /**
     * Login via username ATAU email
     */
    public function getUserByIdentifier(string $identifier)
    {
        $builder = $this->db->table($this->table);
        $builder->select('tb_karyawan.*, tb_master_level_karyawan.nama_level as level');
        $builder->join('tb_master_level_karyawan', 'tb_master_level_karyawan.id = tb_karyawan.id_level');

        if (str_contains($identifier, '@')) {
            $builder->where('email', $identifier);
        } else {
            $builder->where('username', $identifier);
        }

        return $builder->get()->getRow();
    }
}