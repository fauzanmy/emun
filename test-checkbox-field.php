<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\CheckboxField;

$field = new CheckboxField();

$config = [
    'name'     => 'is_public',
    'label'    => 'Public Access',
    'type'     => 'checkbox',
    'required' => false,
];

// Test 1: Normalize checked checkbox.
$value = $field->normalize('1', $config);

echo "Test 1 - Normalize checked checkbox:\n";
var_export($value);
echo "\n";

// Test 2: Normalize unchecked checkbox.
$unchecked = $field->normalize('0', $config);

echo "\nTest 2 - Normalize unchecked checkbox:\n";
var_export($unchecked);
echo "\n";

// Test 3: Validate checked checkbox.
$errors = $field->validate(
    $value,
    $config,
    'is_public'
);

echo "\nTest 3 - Validate checked checkbox:\n";
var_export($errors);
echo "\n";

// Test 4: Validate unchecked optional checkbox.
$uncheckedErrors = $field->validate(
    $unchecked,
    $config,
    'is_public'
);

echo "\nTest 4 - Validate unchecked optional checkbox:\n";
var_export($uncheckedErrors);
echo "\n";

// Test 5: Reject invalid checkbox value.
$invalidValue = $field->normalize('yes', $config);

$invalidErrors = $field->validate(
    $invalidValue,
    $config,
    'is_public'
);

echo "\nTest 5 - Reject invalid checkbox value:\n";
var_export($invalidErrors);
echo "\n";

// Test 6: Validate required checkbox when unchecked.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    null,
    $requiredConfig,
    'is_public'
);

echo "\nTest 6 - Validate required unchecked checkbox:\n";
var_export($requiredErrors);
echo "\n";

// Test 7: Display checkbox value.
$displayValue = $field->display(true, $config);

echo "\nTest 7 - Display checked checkbox:\n";
var_export($displayValue);
echo "\n";

// Test 8: Render checked checkbox.
$html = $field->render(
    'metadata[is_public]',
    $config,
    true
);

echo "\nTest 8 - Render checked checkbox:\n";
echo $html . "\n";

// Test 9: Render unchecked checkbox.
$uncheckedHtml = $field->render(
    'metadata[is_public]',
    $config,
    false
);

echo "\nTest 9 - Render unchecked checkbox:\n";
echo $uncheckedHtml . "\n";
