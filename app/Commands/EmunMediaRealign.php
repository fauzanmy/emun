<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Thumbnails\ThumbnailRealigner;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class EmunMediaRealign extends BaseCommand
{
	protected $group       = 'Emun';
	protected $name        = 'emun:media-realign';
	protected $description = 'Move S3 thumbnail objects into the area of their access level (dry run unless --execute).';
	protected $usage       = 'emun:media-realign [--execute]';
	protected $options     = [
		'--execute' => 'Move the objects. Without it nothing is written.',
	];

	public function run(array $params)
	{
		$execute = array_key_exists('execute', CLI::getOptions());

		CLI::write($execute ? 'Realigning thumbnail objects' : 'Dry run: nothing will be written', 'yellow');
		CLI::newLine();

		try {
			$result = (new ThumbnailRealigner())->run($execute);
		} catch (Throwable $e) {
			CLI::error($e->getMessage());

			return EXIT_ERROR;
		}

		CLI::write('Already in place: ' . $result['ok']);
		CLI::write($execute ? 'Moved:            ' . $result['moved'] : 'To move:          ' . $result['would_move']);
		CLI::write('Skipped (not S3): ' . $result['skipped']);

		foreach ($result['missing'] as $path) {
			CLI::write('Missing object:   ' . $path, 'yellow');
		}

		foreach ($result['failed'] as $message) {
			CLI::error('Failed: ' . $message);
		}

		if (! $execute) {
			CLI::newLine();
			CLI::write('Run again with --execute to apply.');
		}

		return $result['failed'] === [] ? EXIT_SUCCESS : EXIT_ERROR;
	}
}
