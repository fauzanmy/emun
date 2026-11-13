<?php

namespace Config;

use CodeIgniter\Settings\Config\Settings as BaseSettings;

class Settings extends BaseSettings
{
    public $handlers = ENVIRONMENT === 'testing'
        ? ['array']
        : ['database'];
}