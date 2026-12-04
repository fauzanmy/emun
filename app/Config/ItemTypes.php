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
}