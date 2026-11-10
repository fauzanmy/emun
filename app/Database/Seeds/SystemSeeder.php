<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;

class SystemSeeder extends Seeder
{
    public function run(): void
    {
        if (! $this->db->tableExists('settings')) {
            throw new RuntimeException(
                'Settings table does not exist. Run migrations first.'
            );
        }

        $settings = [
            [
                'class' => 'System',
                'key'   => 'allow_downloads',
                'value' => '1',
                'type'  => 'boolean',
            ],
            [
                'class' => 'System',
                'key'   => 'maintenance_mode',
                'value' => '0',
                'type'  => 'boolean',
            ],
        ];

        $now = date('Y-m-d H:i:s');

        foreach ($settings as $setting) {
            $exists = $this->db
                ->table('settings')
                ->where('class', $setting['class'])
                ->where('key', $setting['key'])
                ->countAllResults() > 0;

            if ($exists) {
                continue;
            }

            $setting['created_at'] = $now;
            $setting['updated_at'] = $now;

            if (! $this->db->table('settings')->insert($setting)) {
                throw new RuntimeException(
                    'Unable to initialize system settings.'
                );
            }
        }
    }
}
