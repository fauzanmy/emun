<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemSeeder extends Seeder
{
	public function run()
	{
		helper(['ulid', 'text']); // Ditambahkan helper text jika dibutuhkan

		$faker = Factory::create('id_ID');

		@require APPPATH . 'Database/Seeds/thesisTitle.php';
		@require APPPATH . 'Database/Seeds/bookTitles.php';
		@require APPPATH . 'Database/Seeds/documentTitles.php';
		@require APPPATH . 'Database/Seeds/mediaTitles.php';

		$thesisTitles   = $thesisTitles ?? [];
		$bookTitles     = $bookTitles ?? [];
		$documentTitles = $documentTitles ?? [];
		$mediaTitles    = $mediaTitles ?? [];

		$collectionsFromDb = $this->db->table('collections')->get()->getResultArray();
		$collectionMap     = array_column($collectionsFromDb, 'id', 'slug');

		$groupUsers = $this->db->table('auth_groups_users')->get()->getResultArray();
		$usersByGroup = [];
		foreach ($groupUsers as $row) {
			$usersByGroup[$row['group']][] = (int)$row['user_id'];
		}

		$allUsersFromDb = $this->db->table('users')->get()->getResultArray();
		$allUserIds = !empty($allUsersFromDb) ? array_column($allUsersFromDb, 'id') : [1];

		if (!empty($usersByGroup)) {
			$allUserIds = array_merge($allUserIds, ...array_values($usersByGroup));
			$allUserIds = array_unique($allUserIds);
		}

		// --- PROSES TAGS ---
		$totalTagsCreated = 30;
		$tagIds = [];
		for ($i = 0; $i < $totalTagsCreated; $i++) {
			$tagName = $faker->word . ' ' . $faker->unique()->word;
			$tagSlug = url_title($tagName, '-', true);

			$existingTag = $this->db->table('tags')->where('slug', $tagSlug)->get()->getRowArray();

			if ($existingTag) {
				$tagIds[] = (int) $existingTag['id'];
			} else {
				$this->db->table('tags')->insert([
					'name'       => ucwords($tagName),
					'slug'       => $tagSlug,
					'created_at' => date('Y-m-d H:i:s')
				]);
				$tagIds[] = $this->db->insertID();
			}
		}
		$faker->unique(true);

		$targets = [
			'thesis' => [
				'titles' => $thesisTitles,
				'count'  => count($thesisTitles),
				'roles'  => ['author'],
				'type'   => 'thesis'
			],
			'books' => [
				'titles' => $bookTitles,
				'count'  => count($bookTitles),
				'roles'  => ['editor'],
				'type'   => 'book'
			],
			'documents' => [
				'titles' => $documentTitles,
				'count'  => count($documentTitles),
				'roles'  => ['editor', 'admin', 'superadmin'],
				'type'   => 'document'
			],
			'media' => [
				'titles' => $mediaTitles,
				'count'  => count($mediaTitles),
				'roles'  => ['superadmin', 'admin', 'editor', 'author', 'user'],
				'type'   => 'media'
			],
		];

		$summaryCounts = [];
		$totalItems = 0;
		$totalEvents = 0;
		$totalLikes = 0;

		// Hidupkan kembali transaksi database agar eksekusi seeder melesat cepat
		$this->db->transStart();

		foreach ($targets as $slug => $config) {
			if (!isset($collectionMap[$slug]) || $config['count'] === 0) {
				$summaryCounts[$slug] = 0;
				continue;
			}

			$collectionId = $collectionMap[$slug];
			$availableUserIds = [];
			foreach ($config['roles'] as $role) {
				if (isset($usersByGroup[$role])) {
					$availableUserIds = array_merge($availableUserIds, $usersByGroup[$role]);
				}
			}
			if (empty($availableUserIds)) {
				$availableUserIds = $allUserIds;
			}

			$countersBatch    = [];
			$filesBatch       = [];
			$eventsBatch      = [];
			$likesBatch       = [];
			$permissionsBatch = [];
			$itemTagsBatch    = [];

			for ($i = 0; $i < $config['count']; $i++) {
				$title = $config['titles'][$i];
				$uploaderId = $availableUserIds[array_rand($availableUserIds)];
				$itemUlid = generate_ulid();

				// PERBAIKAN: Generate slug unik berdasarkan kombinasi judul dan potongan ULID
				$baseSlug = url_title($title, '-', true);
				$itemSlug = substr($baseSlug, 0, 180) . '-' . strtolower(substr($itemUlid, -6));

				$this->db->table('items')->insert([
					'ulid'             => $itemUlid,
					'collection_id'    => $collectionId,
					'uploaded_by'      => $uploaderId,
					'title'            => $title,
					'slug'             => $itemSlug, // Kolom slug sekarang terisi aman dan unik!
					'item_type'		   => 'document',
					'metadata_schema'  => $config['type'],
					'item_date'        => $faker->date(),
					'status'           => $faker->randomElement(['published', 'published', 'draft']),
					'creator'          => $faker->name,
					'metadata'         => json_encode(['size_type' => 'standard', 'locale' => 'id_ID']),
					'metadata_version' => 1,
					'created_at'       => date('Y-m-d H:i:s'),
					'updated_at'       => date('Y-m-d H:i:s'),
				]);

				$itemId = $this->db->insertID();

				$views = $faker->numberBetween(50, 2000);
				$downloads = $faker->numberBetween(5, (int)($views / 2));
				$likes = $faker->numberBetween(0, (int)($views / 4));

				$countersBatch[] = [
					'item_id'        => $itemId,
					'view_count'     => $views,
					'download_count' => $downloads,
					'like_count'     => $likes,
					'updated_at'     => date('Y-m-d H:i:s'),
				];

				$filesBatch[] = [
					'item_id'       => $itemId,
					'kind'          => 'original',
					'original_name' => $faker->word . '.' . $faker->fileExtension,
					'stored_name'   => $faker->md5 . '.' . $faker->fileExtension,
					'is_primary'    => 1,
					'disk'          => 'local',
					'path'          => 'storage/uploads/' . date('Ym'),
					'mime_type'     => $faker->mimeType,
					'extension'     => $faker->fileExtension,
					'file_size'     => $faker->numberBetween(10240, 51200000),
					'checksum'      => $faker->sha256,
					'created_at'    => date('Y-m-d H:i:s'),
				];

				$eventLoopCount = $faker->numberBetween(1, 4);
				for ($e = 0; $e < $eventLoopCount; $e++) {
					$eventsBatch[] = [
						'item_id'    => $itemId,
						'user_id'    => $faker->boolean(70) ? $allUserIds[array_rand($allUserIds)] : null,
						'session_id' => $faker->md5,
						'event_type' => $faker->randomElement(['view', 'view', 'download']),
						'ip_address' => $faker->ipv4,
						'user_agent' => $faker->userAgent,
						'referer'    => $faker->url,
						'created_at' => date('Y-m-d H:i:s'),
					];
					$totalEvents++;
				}

				if ($likes > 0) {
					$likedUsers = (array) array_rand(array_flip($allUserIds), min($likes, count($allUserIds)));
					foreach ($likedUsers as $lUserId) {
						$likesBatch[] = [
							'item_id'    => $itemId,
							'user_id'    => $lUserId,
							'created_at' => date('Y-m-d H:i:s'),
						];
						$totalLikes++;
					}
				}

				$permissionsBatch[] = [
					'item_id'    => $itemId,
					'group_name' => 'user',
					'can_view'   => 1,
					'can_download' => $faker->boolean(80) ? 1 : 0,
					'created_at' => date('Y-m-d H:i:s'),
				];

				$randomTags = (array) array_rand(array_flip($tagIds), $faker->numberBetween(1, 3));
				foreach ($randomTags as $tId) {
					$itemTagsBatch[] = [
						'item_id' => $itemId,
						'tag_id'  => $tId,
					];
				}
			}

			if (!empty($countersBatch)) $this->db->table('item_counters')->insertBatch($countersBatch);
			if (!empty($filesBatch)) $this->db->table('item_files')->insertBatch($filesBatch);
			if (!empty($eventsBatch)) $this->db->table('item_events')->insertBatch($eventsBatch);
			if (!empty($likesBatch)) $this->db->table('item_likes')->insertBatch($likesBatch);
			if (!empty($permissionsBatch)) $this->db->table('item_permissions')->insertBatch($permissionsBatch);
			if (!empty($itemTagsBatch)) $this->db->table('item_tags')->insertBatch($itemTagsBatch);

			$summaryCounts[$slug] = $config['count'];
			$totalItems += $config['count'];
		}

		$this->db->table('settings')->insertBatch([
			['class' => 'System', 'key' => 'allow_downloads', 'value' => '1', 'type' => 'boolean', 'context' => null, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')],
			['class' => 'System', 'key' => 'maintenance_mode', 'value' => '0', 'type' => 'boolean', 'context' => null, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]
		]);

		$this->db->transComplete();

		$this->printSummary($summaryCounts, $totalItems, $totalTagsCreated, $totalEvents, $totalLikes);
	}

	private function printSummary(array $summaryCounts, int $totalItems, int $totalTags, int $totalEvents, int $totalLikes): void
	{
		CLI::newLine();
		CLI::write('✓ ItemSeeder completed successfully!', 'green');
		CLI::write(str_repeat('─', 45));

		foreach ($summaryCounts as $collection => $count) {
			CLI::write(sprintf('  %-12s : %d items generated', ucfirst($collection), $count));
		}

		CLI::write(str_repeat('─', 45));
		CLI::write(sprintf('  Total Master Items : %d items', $totalItems));
		CLI::write(sprintf('  Total Tags Created : %d tags', $totalTags), 'blue');
		CLI::write(sprintf('  Total Item Files   : %d original attachments', $totalItems));
		CLI::write(sprintf('  Total User Likes   : %d records', $totalLikes));
		CLI::write(sprintf('  Total Log Events   : %d logs (views/downloads)', $totalEvents));
		CLI::write(sprintf('  System Settings    : 2 default options set'));
		CLI::write(str_repeat('─', 45));
		CLI::newLine();
	}
}
