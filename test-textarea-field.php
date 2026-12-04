<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\TextareaField;

$field = new TextareaField();

$config = [
    'name'       => 'rights',
    'label'      => 'Rights',
    'type'       => 'textarea',
    'required'   => false,
    'max_length' => 10000,
];

// Test 1: Normalize textarea.
$value = $field->normalize(
    '  This item is available for educational use.  ',
    $config
);

echo "Test 1 - Normalize textarea:\n";
var_export($value);
echo "\n";

// Test 2: Validate textarea.
$errors = $field->validate(
    $value,
    $config,
    'rights'
);

echo "\nTest 2 - Validate textarea:\n";
var_export($errors);
echo "\n";

// Test 3: Normalize empty textarea.
$emptyValue = $field->normalize('   ', $config);

echo "\nTest 3 - Normalize empty textarea:\n";
var_export($emptyValue);
echo "\n";

// Test 4: Validate required textarea.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    $emptyValue,
    $requiredConfig,
    'rights'
);

echo "\nTest 4 - Validate required textarea:\n";
var_export($requiredErrors);
echo "\n";

// Test 5: Reject value exceeding max_length.
$shortConfig = $config;
$shortConfig['max_length'] = 20;

$invalidErrors = $field->validate(
    str_repeat('A', 30),
    $shortConfig,
    'rights'
);

echo "\nTest 5 - Reject excessive length:\n";
var_export($invalidErrors);
echo "\n";

// Test 6: Render HTML.
$html = $field->render(
    'metadata[rights]',
    $config,
    'Educational use only.'
);

echo "\nTest 6 - Render HTML:\n";
echo $html . "\n";

// Test 7: Escape HTML.
$escapedHtml = $field->render(
    'metadata[rights]',
    $config,
    '<script>alert("test")</script>'
);

echo "\nTest 7 - Escape HTML:\n";
echo $escapedHtml . "\n";
