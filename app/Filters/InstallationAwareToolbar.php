<?php

namespace App\Filters;

use App\Services\InstallationService;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class InstallationAwareToolbar extends DebugToolbar
{
    public function after(
        RequestInterface $request,
        ResponseInterface $response,
        $arguments = null
    ) {
        $installation = new InstallationService();

        if (! $installation->isInstalled()) {
            return $response;
        }

        return parent::after($request, $response, $arguments);
    }
}