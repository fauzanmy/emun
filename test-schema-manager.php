<?php

require __DIR__ . '/vendor/autoload.php';

define('ROOTPATH', __DIR__ . DIRECTORY_SEPARATOR);
define('APPPATH', ROOTPATH . 'app' . DIRECTORY_SEPARATOR);
define('WRITEPATH', ROOTPATH . 'writable' . DIRECTORY_SEPARATOR);

require APPPATH . 'Libraries/Metadata/MetadataSchemaManager.php';

$manager = new \App\Libraries\Metadata\MetadataSchemaManager();

echo "Schema list:\n";

foreach ($manager->all() as $key => $schema) {
    echo sprintf(
        "- %s | %s | v%d | %s | %s\n",
        $key,
        $schema['label'],
        $schema['version'],
        $schema['source'],
        $schema['active'] ? 'active' : 'inactive'
    );
}

echo "\nGeneral schema:\n";

var_export($manager->get('general'));

echo "\n\nWarnings:\n";

var_export($manager->warnings());