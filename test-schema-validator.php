<?php

declare(strict_types=1);

define('ROOTPATH', __DIR__ . DIRECTORY_SEPARATOR);
define('APPPATH', ROOTPATH . 'app' . DIRECTORY_SEPARATOR);

require ROOTPATH . 'vendor/autoload.php';

$schemaPath = APPPATH . 'Schemas/general.json';

$schema = json_decode(
    file_get_contents($schemaPath),
    true,
    512,
    JSON_THROW_ON_ERROR
);

$validator = new \App\Libraries\Metadata\SchemaValidator([
    'document' => 'Document',
    'image'    => 'Image',
    'audio'    => 'Audio',
    'video'    => 'Video',
    'dataset'  => 'Dataset',
]);

$errors = $validator->validate($schema);

if ($errors === []) {
    echo "Schema validation passed.\n";
} else {
    echo "Schema validation failed:\n";

    foreach ($errors as $error) {
        echo "- {$error}\n";
    }

    exit(1);
}
