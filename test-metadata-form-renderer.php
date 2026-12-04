<?php

declare(strict_types=1);

use App\Libraries\Metadata\Fields\FieldTypeInterface;
use App\Libraries\Metadata\Fields\TextField;
use App\Libraries\Metadata\Fields\TextareaField;
use App\Libraries\Metadata\Fields\NumberField;
use App\Libraries\Metadata\Fields\DateField;
use App\Libraries\Metadata\Fields\SelectField;
use App\Libraries\Metadata\Fields\CheckboxField;
use App\Libraries\Metadata\Fields\RepeaterField;
use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\Rendering\MetadataFormRenderer;

require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeInterface.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/TextareaField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/NumberField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/DateField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/SelectField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/CheckboxField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/RepeaterField.php';
require __DIR__ . '/app/Libraries/Metadata/Fields/FieldTypeRegistry.php';
require __DIR__ . '/app/Libraries/Metadata/Rendering/MetadataFormRenderer.php';

$renderer = new MetadataFormRenderer(
    new FieldTypeRegistry()
);

$fields = [
    [
        'name' => 'language',
        'label' => 'Language',
        'type' => 'text',
        'required' => false,
    ],
    [
        'name' => 'date_created',
        'label' => 'Date Created',
        'type' => 'date',
        'required' => false,
    ],
    [
        'name' => 'rights',
        'label' => 'Rights',
        'type' => 'textarea',
        'required' => false,
    ],
    [
        'name' => 'creators',
        'label' => 'Creators',
        'type' => 'repeater',
        'required' => false,
        'fields' => [
            [
                'name' => 'name',
                'label' => 'Name',
                'type' => 'text',
                'required' => true,
            ],
            [
                'name' => 'type',
                'label' => 'Creator Type',
                'type' => 'select',
                'options' => [
                    'person',
                    'organization',
                ],
            ],
        ],
    ],
];

$values = [
    'language' => 'Indonesian',
    'date_created' => '2024-01-15',
    'rights' => 'Public domain',
    'creators' => [
        [
            'name' => 'Ahmad',
            'type' => 'person',
        ],
    ],
];

$html = $renderer->render($fields, $values);

$checks = [
    'Language input' => 'name="metadata[language]"',
    'Date input' => 'name="metadata[date_created]"',
    'Textarea' => 'name="metadata[rights]"',
    'Repeater input' => 'name="metadata[creators][0][name]"',
    'Existing language value' => 'value="Indonesian"',
    'Existing creator value' => 'value="Ahmad"',
];

foreach ($checks as $label => $expected) {
    if (! str_contains($html, $expected)) {
        echo "FAILED: {$label}\n";
        exit(1);
    }

    echo "PASSED: {$label}\n";
}

echo "\nAll MetadataFormRenderer tests passed.\n";