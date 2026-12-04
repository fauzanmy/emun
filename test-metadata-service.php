<?php

declare(strict_types=1);

use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\SchemaValidator;
use App\Libraries\Metadata\MetadataService;
use App\Libraries\Metadata\Fields\FieldTypeRegistry;

// Stub logger untuk pengujian mandiri di luar CodeIgniter.
if (! function_exists('log_message')) {
    function log_message(
        string $level,
        string $message,
        array $context = []
    ): void {
        // No operation.
    }
}

require __DIR__ . '/app/Libraries/Metadata/SchemaValidator.php';
require __DIR__ . '/app/Libraries/Metadata/MetadataSchemaManager.php';

require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeInterface.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextareaField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/NumberField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/DateField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/SelectField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/CheckboxField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/RepeaterField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeRegistry.php';

require __DIR__ . '/app/Libraries/Metadata/MetadataService.php';

function assertSameValue(
    mixed $expected,
    mixed $actual,
    string $message
): void {
    if ($expected !== $actual) {
        echo "FAILED: {$message}\n";
        echo "Expected:\n";
        var_export($expected);
        echo "\nActual:\n";
        var_export($actual);
        echo "\n";

        exit(1);
    }

    echo "PASSED: {$message}\n";
}

$schemaManager = new MetadataSchemaManager(
    __DIR__ . '/app/Schemas',
    __DIR__ . '/writable/schemas',
    new SchemaValidator()
);

$registry = new FieldTypeRegistry();

$service = new MetadataService(
    $schemaManager,
    $registry
);

// Test 1: Schema general berhasil ditemukan.
$schema = $service->getSchema('general');

assertSameValue(
    true,
    $schema !== null,
    'Load active general schema'
);

// Test 2: Metadata baru digabung dengan metadata lama.
$existing = [
    'language' => 'English',
    'rights' => 'Previous rights',
    'legacy_note' => 'Keep this value',
];

$submitted = [
    'language' => 'Indonesian',
    'rights' => '',
];

$result = $service->prepare(
    'general',
    $submitted,
    $existing
);

assertSameValue(
    'Indonesian',
    $result['metadata']['language'] ?? null,
    'Submitted value replaces existing value'
);

assertSameValue(
    false,
    array_key_exists('rights', $result['metadata']),
    'Empty submitted value removes existing key'
);

assertSameValue(
    'Keep this value',
    $result['metadata']['legacy_note'] ?? null,
    'Unknown existing metadata is preserved'
);

assertSameValue(
    [],
    $result['errors'],
    'Valid metadata has no validation errors'
);

// Test 3: Field yang tidak dikirim tetap dipertahankan.
$result = $service->prepare(
    'general',
    ['language' => 'Indonesian'],
    [
        'date_created' => '2020-01-01',
        'language' => 'English',
    ]
);

assertSameValue(
    '2020-01-01',
    $result['metadata']['date_created'] ?? null,
    'Unsubmitted field retains existing value'
);

// Test 4: Repeater subfield wajib tetap divalidasi.
$result = $service->prepare(
    'general',
    [
        'creators' => [
            [
                'name' => '',
                'type' => 'person',
            ],
        ],
    ]
);

assertSameValue(
    true,
    count($result['errors']) > 0,
    'Required repeater subfield is validated'
);

// Test 5: Encoding metadata menghasilkan JSON object.
$json = $service->encode([
    'language' => 'Bahasa Indonesia',
]);

assertSameValue(
    '{"language":"Bahasa Indonesia"}',
    $json,
    'Metadata JSON encoding'
);

// Test 6: Metadata kosong harus menjadi object, bukan array.
assertSameValue(
    '{}',
    $service->encode([]),
    'Empty metadata is encoded as JSON object'
);

// Test 7: Decode metadata JSON.
$decoded = $service->decode(
    '{"language":"Indonesian","source":"Archive"}'
);

assertSameValue(
    'Indonesian',
    $decoded['language'] ?? null,
    'Metadata JSON decoding'
);

// Test 8: JSON tidak valid menghasilkan metadata kosong.
assertSameValue(
    [],
    $service->decode('{invalid json'),
    'Invalid JSON returns empty metadata'
);

// Test 9: Schema yang tidak dikenal ditolak.
$result = $service->prepare(
    'unknown_schema',
    ['language' => 'Indonesian']
);

assertSameValue(
    true,
    count($result['errors']) > 0,
    'Unknown schema is rejected'
);

echo "\nAll MetadataService tests passed.\n";