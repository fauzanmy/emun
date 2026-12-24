<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Metadata\CitationResolver;
use App\Models\ItemModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EmunSchemaCheck extends BaseCommand
{
    protected $group = 'Emun';

    protected $name = 'emun:schema:check';

    protected $description = 'Check metadata schema files and item references.';

    public function run(array $params)
    {
        $schemaManager = service('metadataSchemas');
        $itemModel = new ItemModel();

        $allSchemas = $schemaManager->all();

        $requestedKey = isset($params[0])
            ? trim((string) $params[0])
            : null;

        CLI::write('Checking Metadata Schemas', 'yellow');
        CLI::newLine();

        // Select schemas to display.
        if ($requestedKey !== null && $requestedKey !== '') {
            $schema = $schemaManager->get($requestedKey);

            $schemasToCheck = $schema !== null
                ? [$requestedKey => $schema]
                : [];
        } else {
            $schemasToCheck = $allSchemas;
        }

        $rows = [];

        foreach ($schemasToCheck as $key => $schema) {
            $usageCount = $itemModel
                ->withDeleted()
                ->where('metadata_schema', $key)
                ->countAllResults();

            $fields = $schema['fields'] ?? [];

            $rows[] = [
                (string) $key,
                (string) ($schema['label'] ?? ''),
                (string) ($schema['version'] ?? 1),
                (string) count($fields),
                (string) $usageCount,
                ! empty($schema['active']) ? 'Active' : 'Inactive',
                'OK',
            ];
        }

        if ($rows !== []) {
            CLI::table(
                $rows,
                [
                    'KEY',
                    'LABEL',
                    'VERSION',
                    'FIELDS',
                    'ITEMS',
                    'STATUS',
                    'VALIDATION',
                ]
            );
        } else {
            CLI::write(
                'No matching schema was loaded.',
                'red'
            );
        }

        // Find schema keys referenced by items.
        // withDeleted() includes soft-deleted items.
        $itemSchemaRows = $itemModel
            ->withDeleted()
            ->select('metadata_schema')
            ->distinct()
            ->findAll();

        $unknownReferences = [];

        foreach ($itemSchemaRows as $row) {
            $key = $row['metadata_schema'] ?? null;

            if (! is_string($key) || trim($key) === '') {
                $key = '(empty)';
            }

            if (! isset($allSchemas[$key])) {
                $unknownReferences[$key] = true;
            }
        }

        $unknownKeys = array_keys($unknownReferences);

        if ($requestedKey !== null && $requestedKey !== '') {
            $unknownKeys = array_values(
                array_filter(
                    $unknownKeys,
                    static fn ($key): bool => $key === $requestedKey
                )
            );
        }

        CLI::newLine();
        CLI::write('Item Schema References', 'yellow');

        if ($unknownKeys === []) {
            CLI::write(
                'No item references to unavailable schemas found.',
                'green'
            );
        } else {
            foreach ($unknownKeys as $key) {
                $count = $key === '(empty)'
                    ? $itemModel
                        ->withDeleted()
                        ->groupStart()
                        ->where('metadata_schema', null)
                        ->orWhere('metadata_schema', '')
                        ->groupEnd()
                        ->countAllResults()
                    : $itemModel
                        ->withDeleted()
                        ->where('metadata_schema', $key)
                        ->countAllResults();

                CLI::write(
                    'Unavailable schema "' . $key
                    . '" is referenced by '
                    . $count . ' item(s).',
                    'red'
                );
            }
        }

        // Display warnings collected while loading schema files.
        $warnings = $schemaManager->warnings();

        CLI::newLine();
        CLI::write('Schema File Warnings', 'yellow');

        if ($warnings === []) {
            CLI::write('No schema file warnings.', 'green');
        } else {
            foreach ($warnings as $warning) {
                // Each warning is an array: {file, message}.
                CLI::write('- ' . $warning['file'] . ': ' . $warning['message'], 'red');
            }
        }

        // Citation schemas that would print no tags, or conflicting ones.
        $citationResolver = new CitationResolver();
        $citationWarnings = [];

        foreach ($schemasToCheck as $key => $schema) {
            foreach ($citationResolver->schemaWarnings($schema) as $message) {
                $citationWarnings[] = $key . ': ' . $message;
            }
        }

        CLI::newLine();
        CLI::write('Citation Warnings', 'yellow');

        if ($citationWarnings === []) {
            CLI::write('No citation warnings.', 'green');
        } else {
            foreach ($citationWarnings as $warning) {
                CLI::write('- ' . $warning, 'red');
            }
        }

        CLI::newLine();

        $hasIssues = $unknownKeys !== [] || $warnings !== [] || $citationWarnings !== [];

        if ($requestedKey !== null
            && $requestedKey !== ''
            && ! isset($allSchemas[$requestedKey])
        ) {
            $hasIssues = true;

            CLI::write(
                'Schema "' . $requestedKey . '" was not loaded.',
                'red'
            );
        }

        if ($hasIssues) {
            CLI::write('Schema check completed with issues.', 'red');
        } else {
            CLI::write('Schema check passed.', 'green');
        }
    }
}
