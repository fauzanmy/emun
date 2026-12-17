<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Thumbnails\ThumbnailImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class EmunMediaImport extends BaseCommand
{
	protected $group       = 'Emun';
	protected $name        = 'emun:media-import';
	protected $description = 'Convert v0.7.4 thumbnails to thumbnail assets (dry run unless --execute).';
	protected $usage       = 'emun:media-import [--execute] [--item ID]';
	protected $options     = [
		'--execute' => 'Apply the changes. Without it nothing is written.',
		'--item'    => 'Only process this item id.',
	];

	public function run(array $params)
	{
		$options = CLI::getOptions();
		$execute = array_key_exists('execute', $options);

		// CodeIgniter reads "--item 1"; "--item=1" would arrive as a key named "item=1".
		$itemOpt = $options['item'] ?? null;

		foreach ($options as $key => $value) {
			if (is_string($key) && str_starts_with($key, 'item=')) {
				$itemOpt = substr($key, 5);
			}
		}

		if ($itemOpt !== null && ! (is_string($itemOpt) && ctype_digit($itemOpt))) {
			CLI::error('--item needs an item id, for example: --item 1');

			return EXIT_ERROR;
		}

		$itemId = $itemOpt !== null ? (int) $itemOpt : null;

		$importer = new ThumbnailImporter();

		CLI::write($execute ? 'Importing thumbnails' : 'Dry run: nothing will be written', 'yellow');
		CLI::newLine();

		try {
			$plan = $importer->plan($itemId);
		} catch (Throwable $e) {
			CLI::error('Cannot build the plan: ' . $e->getMessage());

			return EXIT_ERROR;
		}

		CLI::write('Already migrated rows: ' . $plan['already_migrated']);
		CLI::write('Assets to create:      ' . count($plan['groups']));
		CLI::newLine();

		foreach ($plan['groups'] as $group) {
			$status = $group['issues'] === [] ? 'ok' : 'BLOCKED';
			CLI::write(
				sprintf('  %-8s %s', $status, $importer->label($group)),
				$group['issues'] === [] ? 'green' : 'red'
			);

			foreach ($group['issues'] as $issue) {
				CLI::write('           ! ' . $issue, 'red');
			}

			foreach ($group['notes'] as $note) {
				CLI::write('           - ' . $note);
			}
		}

		CLI::newLine();

		if (! $execute) {
			CLI::write('Run again with --execute to apply. Blocked groups are skipped and left untouched.', 'yellow');

			return EXIT_SUCCESS;
		}

		$manifest = WRITEPATH . 'media-import/manifest-' . date('Ymd-His') . '.jsonl';
		$report   = $importer->run(true, $manifest, $itemId, static fn (string $line) => CLI::write('  ' . $line));

		CLI::newLine();
		CLI::write('Assets created: ' . $report['assets'] . ' (moved ' . $report['migrated'] . ', generated ' . $report['generated'] . ')');
		CLI::write('Failed/blocked:  ' . $report['failed']);

		foreach ($report['errors'] as $error) {
			CLI::error('  ' . $error);
		}

		if (is_file($manifest)) {
			CLI::write('Old objects are kept. Their list: ' . $manifest, 'yellow');
		}

		return $report['failed'] > 0 ? EXIT_ERROR : EXIT_SUCCESS;
	}
}
