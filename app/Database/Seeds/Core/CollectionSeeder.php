<?php

namespace App\Database\Seeds\Core;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;

class CollectionSeeder extends Seeder
{
	public function run()
	{
		$superadmin = $this->db->table('auth_groups_users')->where('group', 'superadmin')->get()->getRowArray();
		$userId = $superadmin ? $superadmin['user_id'] : 1;

		$collections = [
			['parent_id' => null, 'created_by' => $userId, 'name' => 'Thesis', 'slug' => 'thesis', 'description' => 'Academic theses and dissertations.', 'visibility' => 'public', 'sort_order' => 1, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
			['parent_id' => null, 'created_by' => $userId, 'name' => 'Books', 'slug' => 'books', 'description' => 'Digital books and textbooks.', 'visibility' => 'public', 'sort_order' => 2, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
			['parent_id' => null, 'created_by' => $userId, 'name' => 'Documents', 'slug' => 'documents', 'description' => 'Official institutional documents and papers.', 'visibility' => 'private', 'sort_order' => 3, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
			['parent_id' => null, 'created_by' => $userId, 'name' => 'Media', 'slug' => 'media', 'description' => 'Multimedia assets including photos and videos.', 'visibility' => 'public', 'sort_order' => 4, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
		];

		$this->db->table('collections')->insertBatch($collections);
		CLI::write('  ✓ CollectionSeeder completed successfully!', 'green');
	}
}
