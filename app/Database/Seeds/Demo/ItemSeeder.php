<?php

namespace App\Database\Seeds\Demo;

use CodeIgniter\Database\Seeder;
use CodeIgniter\CLI\CLI;
use Faker\Factory;

class ItemSeeder extends Seeder
{
	public function run()
	{
		helper(['ulid', 'text']);

		$faker = Factory::create('id_ID');

		// Load title data.
		@require APPPATH . 'Database/Seeds/Data/thesisTitles.php';
		@require APPPATH . 'Database/Seeds/Data/bookTitles.php';
		@require APPPATH . 'Database/Seeds/Data/documentTitles.php';
		@require APPPATH . 'Database/Seeds/Data/mediaTitles.php';

		$thesisTitles   = $thesisTitles ?? [];
		$bookTitles     = $bookTitles ?? [];
		$documentTitles = $documentTitles ?? [];
		$mediaTitles    = $mediaTitles ?? [];

		$collectionsFromDb = $this->db
			->table('collections')
			->get()
			->getResultArray();

		$collectionMap = array_column(
			$collectionsFromDb,
			'id',
			'slug'
		);

		$groupUsers = $this->db
			->table('auth_groups_users')
			->get()
			->getResultArray();

		$usersByGroup = [];

		foreach ($groupUsers as $row) {
			$usersByGroup[$row['group']][] = (int) $row['user_id'];
		}

		$allUsersFromDb = $this->db
			->table('users')
			->get()
			->getResultArray();

		$allUserIds = ! empty($allUsersFromDb)
			? array_map('intval', array_column($allUsersFromDb, 'id'))
			: [];

		if (! empty($usersByGroup)) {
			$allUsersFromGroups = array_merge(
				...array_values($usersByGroup)
			);

			$allUserIds = array_merge(
				$allUserIds,
				$allUsersFromGroups
			);

			$allUserIds = array_unique($allUserIds);
		}

		$targets = [
			'thesis' => [
				'titles' => $thesisTitles,
				'roles'  => ['author'],
				'type'   => 'thesis',
			],
			'books' => [
				'titles' => $bookTitles,
				'roles'  => ['editor'],
				'type'   => 'book',
			],
			'documents' => [
				'titles' => $documentTitles,
				'roles'  => ['editor', 'admin', 'superadmin'],
				'type'   => 'document',
			],
			'media' => [
				'titles' => $mediaTitles,
				'roles'  => ['superadmin', 'admin', 'editor', 'author', 'user'],
				'type'   => 'media',
			],
		];

		$totalItems = 0;

		$this->db->transStart();

		foreach ($targets as $slug => $config) {
			if (
				! isset($collectionMap[$slug])
				|| empty($config['titles'])
			) {
				continue;
			}

			$collectionId = $collectionMap[$slug];
			$availableUserIds = [];

			foreach ($config['roles'] as $role) {
				if (isset($usersByGroup[$role])) {
					$availableUserIds = array_merge(
						$availableUserIds,
						$usersByGroup[$role]
					);
				}
			}

			if (empty($availableUserIds)) {
				$availableUserIds = $allUserIds;
			}

			if (empty($availableUserIds)) {
				continue;
			}

			foreach ($config['titles'] as $title) {
				$itemUlid = generate_ulid();

				$itemSlug = substr(
					url_title($title, '-', true),
					0,
					180
				) . '-' . strtolower(substr($itemUlid, -6));

				$userId = (int) $availableUserIds[
					array_rand($availableUserIds)
				];

				$this->db->table('items')->insert([
					'ulid'             => $itemUlid,
					'collection_id'    => $collectionId,
					'created_by'       => $userId,
					'owner_id'         => $userId,
					'title'            => $title,
					'slug'             => $itemSlug,
					'item_type'        => 'document',
					'metadata_schema'  => $config['type'],
					'status'           => $faker->randomElement([
						'published',
						'published',
						'draft',
					]),
					'metadata'         => json_encode([
						'size_type' => 'standard',
						'locale'    => 'id_ID',
					]),
					'metadata_version' => 1,
					'created_at'       => date('Y-m-d H:i:s'),
					'updated_at'       => date('Y-m-d H:i:s'),
				]);

				$totalItems++;
			}
		}

		$this->db->transComplete();

		CLI::write(
			sprintf(
				'  ↳ Demo ItemSeeder : %d master items deployed.',
				$totalItems
			),
			'green'
		);
	}
}