<?php

declare(strict_types=1);

namespace App\Libraries\SiteAssets;

use RuntimeException;

/**
 * Thrown when a site asset (logo, favicon, OG image) fails validation or
 * processing. The message is safe to show to the dashboard user.
 */
class SiteAssetException extends RuntimeException
{
}