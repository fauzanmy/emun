<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Menu extends BaseConfig
{
    public array $main = [
        [
            'label' => "Dashboard",
            'route' => 'dashboard',
            'icon'  => 'home',
        ],
        [
            'label' => "Settings",
            'route' => 'settings',
            'icon'  => 'settings',
        ],
    ];
}
