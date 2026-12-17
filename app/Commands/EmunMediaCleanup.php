<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Media\MediaCleaner;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class EmunMediaCleanup extends BaseCommand
{
	protected $group       = 'Emun';
	protected $name        = 'emun:media-cleanup';
	protected $description = 'Delete old storage objects listed in the import and migrate manifests, when nothing uses them (dry run unless --execute).';
	protected $usage       = 'emun:media-cleanup [--manifest FILE] [--execute] [--list]';
	protected $options     = [
		'--manifest' => 'One manifest file. Default: every file in writable/media-import and writable/media-migrate.',
		'--execute'  => 'Delete the objects. Without it nothing is deleted.',
		'--list'     => 'List every object.',
	];

	public function run(array $params)
	{
		$options = [];

		foreach (CLI::getOptions() as $key => $value) {
			if (is_string($key) && str_contains($key, '=')) {
				[$key, $value] = explode('=', $key, 2);
			}

			$options[(string) $key] = $value;
		}

		$execute   = array_key_exists('execute', $options);
		$manifests = isset($options['manifest']) && is_string($options['manifest'])
			? [$options['manifest']]
			: array_merge(
				glob(WRITEPATH . 'media-import/*.jsonl') ?: [],
				glob(WRITEPATH . 'media-migrate/*.jsonl') ?: []
			);

		if ($manifests === []) {
			CLI::write('No manifest found. Nothing to clean up.');

			return EXIT_SUCCESS;
		}

		CLI::write($execute ? 'Deleting old objects' : 'Dry run: nothing will be deleted', 'yellow');

		foreach ($manifests as $manifest) {
			CLI::write('  ' . $manifest);
		}

		CLI::newLine();

		try {
			$result = (new MediaCleaner())->run(
				$manifests,
				$execute,
				array_key_exists('list', $options) ? static fn (string $line) => CLI::write('  ' . $line) : null
			);
		} catch (Throwable $e) {
			CLI::error($e->getMessage());

			return EXIT_ERROR;
		}

		CLI::write('Objects in manifests: ' . $result['entries']);
		CLI::write($execute ? 'Deleted:              ' . $result['deleted'] : 'To delete:            ' . $result['would_delete']);
		CLI::write('Still in use (kept):  ' . $result['still_used']);
		CLI::write('Already gone:         ' . $result['gone']);

		foreach ($result['unverified'] as $line) {
			CLI::write('Kept, copy not verified: ' . $line, 'yellow');
		}

		foreach ($result['failed'] as $line) {
			CLI::error('Failed: ' . $line);
		}

		if (! $execute) {
			CLI::newLine();
			CLI::write('Run again with --execute to delete.');
		}

		return $result['failed'] === [] ? EXIT_SUCCESS : EXIT_ERROR;
	}
}
