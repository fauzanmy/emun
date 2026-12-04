<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\TextField;

$field = new TextField();

// Test 1: Normalize single text.
$config = [
    'name'       => 'language',
    'label'      => 'Language',
    'type'       => 'text',
    'max_length' => 100,
];

$value = $field->normalize('  Indonesian  ', $config);

echo "Test 1 - Normalize single text:\n";
var_export($value);
echo "\n";

// Test 2: Validate single text.
$errors = $field->validate($value, $config, 'language');

echo "\nTest 2 - Validate single text:\n";
var_export($errors);
echo "\n";

// Test 3: Normalize multiple text.
$configMultiple = [
    'name'       => 'subjects',
    'label'      => 'Subjects',
    'type'       => 'text',
    'multiple'   => true,
    'max_length' => 255,
];

$valueMultiple = $field->normalize(
    ['History', '', 'Library Science'],
    $configMultiple
);

echo "\nTest 3 - Normalize multiple text:\n";
var_export($valueMultiple);
echo "\n";

// Test 4: Validate multiple text.
$errorsMultiple = $field->validate(
    $valueMultiple,
    $configMultiple,
    'subjects'
);

echo "\nTest 4 - Validate multiple text:\n";
var_export($errorsMultiple);
echo "\n";

// Test 5: Reject invalid value.
$invalidValue = str_repeat('A', 300);

$invalidErrors = $field->validate(
    $invalidValue,
    $config,
    'language'
);

echo "\nTest 5 - Reject text exceeding max_length:\n";
var_export($invalidErrors);
echo "\n";

// Test 6: Render HTML.
$html = $field->render(
    'metadata[language]',
    $config,
    'Indonesian'
);

echo "\nTest 6 - Render HTML:\n";
echo $html . "\n";
