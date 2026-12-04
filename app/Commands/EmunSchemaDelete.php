<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Metadata\MetadataSchemaManager;
use App\Models\ItemModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EmunSchemaDelete extends BaseCommand
{
    protected $group = 'Emun';

    protected $name = 'emun:schema:delete';

    protected $description = 'Delete an unused custom metadata schema.';

    public function run(array $params)
    {
        $key = isset($params[0])
            ? trim((string) $params[0])
            : '';

        if ($key === '') {
            CLI::write(
                'Usage: php spark emun:schema:delete <key>',
                'yellow'
            );

            return;
        }

        // Validate schema key.
        if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key)) {
            CLI::write('Invalid schema key.', 'red');
            return;
        }

        $schemaManager = new MetadataSchemaManager();
        $paths = $schemaManager->paths();

        $builtInFile = rtrim(
            $paths['built_in'],
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR . $key . '.json';

        $customDirectory = realpath($paths['custom']);

        // Built-in schemas are never deletable.
        if (is_file($builtInFile)) {
            CLI::write(
                'Cannot delete a built-in schema: ' . $key,
                'red'
            );

            return;
        }

        if ($customDirectory === false || ! is_dir($customDirectory)) {
            CLI::write(
                'Custom schema directory does not exist.',
                'red'
            );

            return;
        }

        $candidate = $customDirectory
            . DIRECTORY_SEPARATOR
            . $key
            . '.json';

        $schemaFile = realpath($candidate);

        if ($schemaFile === false || ! is_file($schemaFile)) {
            CLI::write(
                'Custom schema file not found: ' . $key,
                'red'
            );

            return;
        }

        // Prevent deleting files outside the custom schema directory.
        if (dirname($schemaFile) !== $customDirectory
            || basename($schemaFile) !== $key . '.json'
        ) {
            CLI::write(
                'Schema file path is outside the allowed directory.',
                'red'
            );

            return;
        }

        // Count all item references, including soft-deleted items.
        $usageCount = (new ItemModel())
            ->withDeleted()
            ->where('metadata_schema', $key)
            ->countAllResults();

        if ($usageCount > 0) {
            CLI::write(
                'Cannot delete schema "' . $key . '".',
                'red'
            );

            CLI::write(
                'It is currently referenced by '
                . $usageCount . ' item(s).',
                'red'
            );

            return;
        }

        CLI::newLine();

        CLI::write('Schema to delete: ' . $key, 'yellow');
        CLI::write('File: ' . $schemaFile);
        CLI::write('Item references: 0');

        CLI::newLine();

        CLI::write(
            'This operation permanently deletes the custom schema file.',
            'red'
        );

        $confirmation = CLI::prompt(
            'Type DELETE to confirm'
        );

        if ($confirmation !== 'DELETE') {
            CLI::write(
                'Deletion cancelled.',
                'yellow'
            );

            return;
        }

        if (! unlink($schemaFile)) {
            CLI::write(
                'Failed to delete schema file.',
                'red'
            );

            return;
        }

        $schemaManager->reload();

        CLI::newLine();

        CLI::write(
            'Custom schema "' . $key . '" deleted successfully.',
            'green'
        );
    }
}
