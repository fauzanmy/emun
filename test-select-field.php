<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\SelectField;

$field = new SelectField();

// Single select configuration.
$config = [
    'name'     => 'creator_type',
    'label'    => 'Creator Type',
    'type'     => 'select',
    'required' => false,
    'options'  => [
        [
            'value' => 'person',
            'label' => 'Person',
        ],
        [
            'value' => 'organization',
            'label' => 'Organization',
        ],
    ],
];

// Test 1: Normalize single selection.
$value = $field->normalize(' person ', $config);

echo "Test 1 - Normalize single selection:\n";
var_export($value);
echo "\n";

// Test 2: Validate valid selection.
$errors = $field->validate(
    $value,
    $config,
    'creator_type'
);

echo "\nTest 2 - Validate valid selection:\n";
var_export($errors);
echo "\n";

// Test 3: Reject invalid selection.
$invalidErrors = $field->validate(
    'unknown',
    $config,
    'creator_type'
);

echo "\nTest 3 - Reject invalid selection:\n";
var_export($invalidErrors);
echo "\n";

// Test 4: Normalize empty selection.
$emptyValue = $field->normalize('', $config);

echo "\nTest 4 - Normalize empty selection:\n";
var_export($emptyValue);
echo "\n";

// Test 5: Validate required selection.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    null,
    $requiredConfig,
    'creator_type'
);

echo "\nTest 5 - Validate required selection:\n";
var_export($requiredErrors);
echo "\n";

// Test 6: Display option label.
$displayValue = $field->display('person', $config);

echo "\nTest 6 - Display option label:\n";
var_export($displayValue);
echo "\n";

// Test 7: Render single select.
$html = $field->render(
    'metadata[creator_type]',
    $config,
    'person'
);

echo "\nTest 7 - Render single select:\n";
echo $html . "\n";

// Multiple select configuration.
$multipleConfig = [
    'name'     => 'subjects',
    'label'    => 'Subjects',
    'type'     => 'select',
    'multiple' => true,
    'required' => false,
    'options'  => [
        'History',
        'Library Science',
        'Education',
    ],
];

// Test 8: Normalize multiple selection.
$multipleValue = $field->normalize(
    ['History', '', 'Education'],
    $multipleConfig
);

echo "\nTest 8 - Normalize multiple selection:\n";
var_export($multipleValue);
echo "\n";

// Test 9: Validate multiple selection.
$multipleErrors = $field->validate(
    $multipleValue,
    $multipleConfig,
    'subjects'
);

echo "\nTest 9 - Validate multiple selection:\n";
var_export($multipleErrors);
echo "\n";

// Test 10: Reject invalid multiple selection.
$invalidMultipleErrors = $field->validate(
    ['History', 'Unknown'],
    $multipleConfig,
    'subjects'
);

echo "\nTest 10 - Reject invalid multiple selection:\n";
var_export($invalidMultipleErrors);
echo "\n";

// Test 11: Display multiple labels.
$multipleDisplay = $field->display(
    ['History', 'Education'],
    $multipleConfig
);

echo "\nTest 11 - Display multiple labels:\n";
var_export($multipleDisplay);
echo "\n";

// Test 12: Render multiple select.
$multipleHtml = $field->render(
    'metadata[subjects]',
    $multipleConfig,
    ['History', 'Education']
);

echo "\nTest 12 - Render multiple select:\n";
echo $multipleHtml . "\n";
