<?php

require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeInterface.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextareaField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/NumberField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/DateField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/SelectField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/CheckboxField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/RepeaterField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeRegistry.php';

use App\Libraries\Metadata\Fields\FieldTypeRegistry;

$registry = new FieldTypeRegistry();

echo "Registered field types:\n";

foreach ($registry->all() as $type) {
    echo "- {$type}: ";
    echo get_class($registry->get($type)) . PHP_EOL;
}

echo "\nRegistry checks:\n";

$types = [
    'text',
    'textarea',
    'number',
    'date',
    'select',
    'checkbox',
    'repeater',
];

foreach ($types as $type) {
    if (! $registry->has($type)) {
        throw new RuntimeException("Missing field type: {$type}");
    }
}

echo "All field types registered successfully.\n";

echo "\nRepeater child component check:\n";

$repeater = $registry->get('repeater');

if (! $repeater instanceof \App\Libraries\Metadata\Fields\RepeaterField) {
    throw new RuntimeException('Repeater component is not registered correctly.');
}

echo "Repeater component registered successfully.\n";