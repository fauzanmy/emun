<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\NumberField;

$field = new NumberField();

$config = [
    'name'     => 'page_count',
    'label'    => 'Page Count',
    'type'     => 'number',
    'required' => false,
    'min'      => 1,
    'max'      => 1000,
];

// Test 1: Normalize integer.
$value = $field->normalize('250', $config);

echo "Test 1 - Normalize integer:\n";
var_export($value);
echo "\n";

// Test 2: Normalize decimal.
$decimalValue = $field->normalize('12.5', $config);

echo "\nTest 2 - Normalize decimal:\n";
var_export($decimalValue);
echo "\n";

// Test 3: Validate valid number.
$errors = $field->validate($value, $config, 'page_count');

echo "\nTest 3 - Validate valid number:\n";
var_export($errors);
echo "\n";

// Test 4: Reject value below minimum.
$belowMin = $field->validate(0, $config, 'page_count');

echo "\nTest 4 - Reject below minimum:\n";
var_export($belowMin);
echo "\n";

// Test 5: Reject value above maximum.
$aboveMax = $field->validate(1500, $config, 'page_count');

echo "\nTest 5 - Reject above maximum:\n";
var_export($aboveMax);
echo "\n";

// Test 6: Reject invalid number.
$invalidValue = $field->normalize('abc', $config);

$invalidErrors = $field->validate(
    $invalidValue,
    $config,
    'page_count'
);

echo "\nTest 6 - Reject invalid number:\n";
var_export($invalidErrors);
echo "\n";

// Test 7: Validate required number.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    null,
    $requiredConfig,
    'page_count'
);

echo "\nTest 7 - Validate required number:\n";
var_export($requiredErrors);
echo "\n";

// Test 8: Render HTML.
$html = $field->render(
    'metadata[page_count]',
    $config,
    250
);

echo "\nTest 8 - Render HTML:\n";
echo $html . "\n";
