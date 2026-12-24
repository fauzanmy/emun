<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\ItemModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EmunSchemaList extends BaseCommand
{
    protected $group = 'Emun';

    protected $name = 'emun:schema:list';

    protected $description = 'List available metadata schemas and their item usage.';

    public function run(array $params)
    {
        $schemaManager = service('metadataSchemas');
        $itemModel = new ItemModel();

        $schemas = $schemaManager->all();
        $rows = [];

        foreach ($schemas as $key => $schema) {
            // Include soft-deleted items in the usage count.
            $usageCount = $itemModel
                ->withDeleted()
                ->where('metadata_schema', $key)
                ->countAllResults();

            $rows[] = [
                (string) $key,
                (string) ($schema['label'] ?? ''),
                (string) ($schema['version'] ?? 1),
                (string) ($schema['source'] ?? 'unknown'),
                ! empty($schema['active']) ? 'Yes' : 'No',
                (string) $usageCount,
            ];
        }

        CLI::write('Available Metadata Schemas', 'yellow');
        CLI::newLine();

        if ($rows === []) {
            CLI::write('No metadata schemas found.', 'yellow');
        } else {
            CLI::table(
                $rows,
                [
                    'KEY',
                    'LABEL',
                    'VERSION',
                    'SOURCE',
                    'ACTIVE',
                    'ITEMS',
                ]
            );
        }

        $warnings = $schemaManager->warnings();

        if ($warnings !== []) {
            CLI::newLine();
            CLI::write('Warnings:', 'red');

            foreach ($warnings as $warning) {
                // Each warning is an array: {file, message}.
                CLI::write('- ' . $warning['file'] . ': ' . $warning['message'], 'red');
            }
        }

        CLI::newLine();
        CLI::write('Total schemas: ' . count($schemas));
    }
}
