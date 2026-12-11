<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Images extends BaseConfig
{
    /** @var array<string, mixed> */
    public array $defaults = [
        'engine'   => 'auto',
        'fallback' => true,
        'format'   => 'webp',
        'quality'  => [
            'webp' => 85,
            'jpeg' => 85,
        ],
        'sharpen' => true,
        'variants' => [
            'small' => [
                'enabled' => true,
                'width'   => 150,
                'height'  => 150,
                'crop'    => true,
            ],
            'medium' => [
                'enabled' => true,
                'width'   => 480,
                'height'  => 480,
                'crop'    => false,
            ],
            'large' => [
                'enabled' => true,
                'width'   => 1024,
                'height'  => 1024,
                'crop'    => false,
            ],
        ],
    ];
}
