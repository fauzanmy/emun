<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\ThumbnailVisibilitySynchronizer;
use App\Models\ItemModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncPublicThumbnails extends BaseCommand
{
	protected $group = 'Emun';

	protected $name = 'thumbnails:sync';

	protected $description = 'Synchronize item thumbnails with the public directory.';

	public function run(array $params)
	{
		$items = (new ItemModel())
			->select('id')
			->findAll();

		$synchronizer = new ThumbnailVisibilitySynchronizer();

		$total = count($items);
		$success = 0;
		$failed = 0;

		CLI::write('Synchronizing public thumbnails...', 'yellow');

		foreach ($items as $item) {
			$result = $synchronizer->sync((int) $item['id']);

			if ($result) {
				$success++;
			} else {
				$failed++;
			}
		}

		CLI::newLine();
		CLI::write('Total items: ' . $total);
		CLI::write('Successful: ' . $success);
		CLI::write('Failed: ' . $failed);

		if ($failed > 0) {
			CLI::write(
				'Some thumbnails could not be synchronized. Check the application log.',
				'red'
			);
		} else {
			CLI::write(
				'Thumbnail synchronization completed.',
				'green'
			);
		}
	}
}