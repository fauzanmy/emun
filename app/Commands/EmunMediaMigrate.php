<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Media\MediaMigrator;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

class EmunMediaMigrate extends BaseCommand
{
	protected $group       = 'Emun';
	protected $name        = 'emun:media-migrate';
	protected $description = 'Copy stored files from one storage disk to another and verify them (dry run unless --execute).';
	protected $usage       = 'emun:media-migrate --from DISK --to DISK [--execute] [--switch] [--list]';
	protected $options     = [
		'--from'    => 'Source disk name, for example local.',
		'--to'      => 'Target disk name, for example s3.',
		'--execute' => 'Copy and verify the objects. Without it nothing is written.',
		'--switch'  => 'With --execute: point the database rows at the target disk once all of their objects are verified.',
		'--list'    => 'List every object.',
	];

	public function run(array $params)
	{
		$options = $this->options();
		$from    = $options['from'] ?? null;
		$to      = $options['to'] ?? null;

		if (! is_string($from) || ! is_string($to) || $from === '' || $to === '') {
			CLI::error('Both --from and --to are required, for example: --from local --to s3');

			return EXIT_ERROR;
		}

		$execute = array_key_exists('execute', $options);
		$switch  = array_key_exists('switch', $options);

		if ($switch && ! $execute) {
			CLI::error('--switch can only be used together with --execute.');

			return EXIT_ERROR;
		}

		CLI::write(
			($execute ? 'Migrating' : 'Dry run: nothing will be written, migrating') . ' from "' . $from . '" to "' . $to . '"',
			'yellow'
		);
		CLI::newLine();

		$verbose  = array_key_exists('list', $options);
		$manifest = WRITEPATH . 'media-migrate/manifest-' . date('Ymd-His') . '.jsonl';

		try {
			$result = (new MediaMigrator())->run(
				$from,
				$to,
				$execute,
				$switch,
				$manifest,
				$verbose ? static fn (string $line) => CLI::write('  ' . $line) : null
			);
		} catch (Throwable $e) {
			CLI::error($e->getMessage());

			return EXIT_ERROR;
		}

		CLI::write('Objects referenced:  ' . $result['objects']);

		if ($execute) {
			CLI::write('Copied:              ' . $result['copied']);
			CLI::write('Already on target:   ' . $result['present']);
			CLI::write('Verified size:       ' . number_format($result['bytes']) . ' bytes');
		} else {
			CLI::write('To copy:             ' . $result['would_copy']);
			CLI::write('Already on target:   ' . $result['present'] . ' (checked by size; SHA-256 is checked with --execute)');
		}

		CLI::write(
			($execute && $switch ? 'Rows switched:       ' : 'Rows that can switch: ')
			. ($execute && $switch ? $result['rows_switched'] : $result['rows_to_switch'])
		);

		foreach ($result['missing'] as $path) {
			CLI::write('Missing on source:   ' . $path, 'yellow');
		}

		foreach ($result['failed'] as $message) {
			CLI::error('Failed: ' . $message);
		}

		CLI::newLine();

		if (! $execute) {
			CLI::write('Run again with --execute to copy. The source is never deleted by this command.');
		} elseif ($result['copied'] + $result['present'] > 0) {
			CLI::write('Manifest of verified objects: ' . $manifest);
		}

		if ($execute && ! $switch) {
			CLI::write('The database still points at "' . $from . '". Add --switch (after setting STORAGE_DEFAULT=' . $to . ') to move the rows.');
		}

		return ($result['failed'] === [] && $result['missing'] === []) ? EXIT_SUCCESS : EXIT_ERROR;
	}

	/**
	 * CodeIgniter reads "--from local"; "--from=local" arrives as a key named "from=local".
	 *
	 * @return array<string, mixed>
	 */
	private function options(): array
	{
		$options = [];

		foreach (CLI::getOptions() as $key => $value) {
			if (is_string($key) && str_contains($key, '=')) {
				[$key, $value] = explode('=', $key, 2);
			}

			$options[(string) $key] = $value;
		}

		return $options;
	}
}
