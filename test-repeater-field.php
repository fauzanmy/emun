<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Libraries\Metadata\Fields\TextField;
use App\Libraries\Metadata\Fields\SelectField;
use App\Libraries\Metadata\Fields\RepeaterField;

$fieldTypes = [
    'text'   => new TextField(),
    'select' => new SelectField(),
];

$field = new RepeaterField($fieldTypes);

$config = [
    'name'       => 'creators',
    'label'      => 'Creators',
    'type'       => 'repeater',
    'required'   => false,
    'max_items'  => 50,
    'fields'     => [
        [
            'name'       => 'name',
            'label'      => 'Name',
            'type'       => 'text',
            'required'   => true,
            'max_length' => 255,
        ],
        [
            'name'     => 'type',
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
        ],
        [
            'name'       => 'role',
            'label'      => 'Role',
            'type'       => 'text',
            'required'   => false,
            'max_length' => 100,
        ],
    ],
];

// Test 1: Normalize repeater rows.
$value = $field->normalize([
    [
        'name' => '  Ahmad  ',
        'type' => 'person',
        'role' => 'Author',
    ],
    [
        'name' => 'Library Organization',
        'type' => 'organization',
        'role' => 'Publisher',
    ],
], $config);

echo "Test 1 - Normalize repeater rows:\n";
var_export($value);
echo "\n";

// Test 2: Validate repeater rows.
$errors = $field->validate(
    $value,
    $config,
    'creators'
);

echo "\nTest 2 - Validate repeater rows:\n";
var_export($errors);
echo "\n";

// Test 3: Remove empty rows.
$withEmptyRows = $field->normalize([
    [
        'name' => 'Ahmad',
        'type' => 'person',
        'role' => 'Author',
    ],
    [
        'name' => '',
        'type' => '',
        'role' => '',
    ],
    [
        'name' => 'Fatimah',
        'type' => 'person',
        'role' => '',
    ],
], $config);

echo "\nTest 3 - Remove empty rows:\n";
var_export($withEmptyRows);
echo "\n";

// Test 4: Reject row with missing required name.
$missingName = $field->normalize([
    [
        'name' => '',
        'type' => 'person',
        'role' => 'Author',
    ],
], $config);

$missingNameErrors = $field->validate(
    $missingName,
    $config,
    'creators'
);

echo "\nTest 4 - Reject missing required name:\n";
var_export($missingNameErrors);
echo "\n";

// Test 5: Reject invalid select option.
$invalidOption = $field->normalize([
    [
        'name' => 'Ahmad',
        'type' => 'unknown',
        'role' => 'Author',
    ],
], $config);

$invalidOptionErrors = $field->validate(
    $invalidOption,
    $config,
    'creators'
);

echo "\nTest 5 - Reject invalid select option:\n";
var_export($invalidOptionErrors);
echo "\n";

// Test 6: Validate required repeater.
$requiredConfig = $config;
$requiredConfig['required'] = true;

$requiredErrors = $field->validate(
    [],
    $requiredConfig,
    'creators'
);

echo "\nTest 6 - Validate required repeater:\n";
var_export($requiredErrors);
echo "\n";

// Test 7: Reject too many rows.
$limitedConfig = $config;
$limitedConfig['max_items'] = 1;

$tooManyErrors = $field->validate(
    [
        ['name' => 'Ahmad', 'type' => 'person', 'role' => 'Author'],
        ['name' => 'Fatimah', 'type' => 'person', 'role' => 'Editor'],
    ],
    $limitedConfig,
    'creators'
);

echo "\nTest 7 - Reject too many rows:\n";
var_export($tooManyErrors);
echo "\n";

// Test 8: Display repeater values.
$displayValue = $field->display(
    $value,
    $config
);

echo "\nTest 8 - Display repeater values:\n";
var_export($displayValue);
echo "\n";

// Test 9: Render repeater HTML.
$html = $field->render(
    'metadata[creators]',
    $config,
    $value
);

echo "\nTest 9 - Render repeater HTML:\n";
echo $html . "\n";
