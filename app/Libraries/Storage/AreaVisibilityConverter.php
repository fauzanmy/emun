<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

use League\Flysystem\AwsS3V3\VisibilityConverter;
use League\Flysystem\Visibility;

/**
 * Flysystem visibility converter for S3 disks that separate public and
 * protected objects by key area instead of by ACL.
 *
 * By default every ACL is empty (S3Storage drops the empty x-amz-acl
 * header before signing), so the disk works on providers without ACL
 * support. When the operator enables S3_USE_ACL, a public object gets the
 * "public-read" ACL, which is how providers without bucket policies expose
 * single objects. Private objects never get an ACL header.
 */
final class AreaVisibilityConverter implements VisibilityConverter
{
	public function __construct(private bool $useAcl = false)
	{
	}

	public function visibilityToAcl(string $visibility): string
	{
		return $this->useAcl && $visibility === Visibility::PUBLIC ? 'public-read' : '';
	}

	public function aclToVisibility(array $grants): string
	{
		return Visibility::PRIVATE;
	}

	public function defaultForDirectories(): string
	{
		return Visibility::PRIVATE;
	}
}
