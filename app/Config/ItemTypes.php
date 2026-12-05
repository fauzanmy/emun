<?php

declare(strict_types=1);

/**
 * @file app/Config/ItemTypes.php
 */

namespace Config;

use CodeIgniter\Config\BaseConfig;

class ItemTypes extends BaseConfig
{
    /**
     * Kind of digital object (what the files are).
     *
     * @var array<string, string>
     */
    public array $types = [
        'document' => 'Document',
        'image'    => 'Image',
        'audio'    => 'Audio',
        'video'    => 'Video',
        'dataset'  => 'Dataset',
    ];

    /**
     * Resolve a submitted item type, falling back when it is unknown.
     */
    public function resolve(mixed $type, string $fallback = 'document'): string
    {
        if (is_string($type) && isset($this->types[$type])) {
            return $type;
        }

        return isset($this->types[$fallback]) ? $fallback : 'document';
    }
}