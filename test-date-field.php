<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\DateField;

$field = new DateField();

$config = [
    'name'     => 'date_created',
    'label'    => 'Date Created',
    'type'     => 'date',
    'required' => false,
];

// Test 1: Normalize valid date.
$value = $field->normalize(' 2025-06-15 ', $config);

echo "Test 1 - Normalize date:\n";
var_export($value);
echo "\n";

// Test 2: Validate valid date.
$errors = $field->validate(
    $value,
    $config,
    'date_created'
);

echo "\nTest 2 - Validate valid date:\n";
var_export($errors);
echo "\n";

// Test 3: Reject invalid calendar date.
$invalidDate = $field->normalize('2025-02-30', $config);

$invalidErrors = $field->validate(
    $invalidDate,
    $config,
    'date_created'
);

echo "\nTest 3 - Reject invalid calendar date:\n";
var_export($invalidErrors);
echo "\n";

// Test 4: Reject invalid date format.
$invalidFormat = $field->normalize('15/06/2025', $config);

$formatErrors = $field->validate(
    $invalidFormat,
    $config,
    'date_created'
);

echo "\nTest 4 - Reject invalid date format:\n";
var_export($formatErrors);
echo "\n";

// Test 5: Normalize empty date.
$emptyValue = $field->normalize('   ', $config);

echo "\nTest 5 - Normalize empty date:\n";
var_export($emptyValue);
echo "\n";

// Test 6: Validate required date.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    null,
    $requiredConfig,
    'date_created'
);

echo "\nTest 6 - Validate required date:\n";
var_export($requiredErrors);
echo "\n";

// Test 7: Reject non-string value.
$typeErrors = $field->validate(
    20250615,
    $config,
    'date_created'
);

echo "\nTest 7 - Reject non-string value:\n";
var_export($typeErrors);
echo "\n";

// Test 8: Render HTML.
$html = $field->render(
    'metadata[date_created]',
    $config,
    '2025-06-15'
);

echo "\nTest 8 - Render HTML:\n";
echo $html . "\n";
