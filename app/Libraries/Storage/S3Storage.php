<?php

declare(strict_types=1);

namespace App\Libraries\Storage;

use Aws\S3\S3ClientInterface;

use Aws\S3\S3Client;
use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use RuntimeException;

class S3Storage implements StorageInterface
{
    private Filesystem $filesystem;

    public function __construct(array $config,?S3ClientInterface $client = null)
    {
        $bucket = $config['bucket'] ?? null;
        $region = $config['region'] ?? null;

        if (! is_string($bucket) || trim($bucket) === '') {
            throw new RuntimeException(
                'S3 bucket is not configured.'
            );
        }

        if (! is_string($region) || trim($region) === '') {
            throw new RuntimeException(
                'S3 region is not configured.'
            );
        }

        $clientConfig = [
            'version'                  => 'latest',
            'region'                   => trim($region),
            'use_path_style_endpoint'  => $this->parseBoolean(
                $config['use_path_style_endpoint'] ?? false
            ),
        ];

        $endpoint = $config['endpoint'] ?? null;

        if ($endpoint !== null && $endpoint !== '') {
            if (
                ! is_string($endpoint)
                || filter_var($endpoint, FILTER_VALIDATE_URL) === false
            ) {
                throw new InvalidArgumentException(
                    'Invalid S3 endpoint.'
                );
            }

            $scheme = strtolower(
                (string) parse_url($endpoint, PHP_URL_SCHEME)
            );

            if (! in_array($scheme, ['http', 'https'], true)) {
                throw new InvalidArgumentException(
                    'S3 endpoint must use HTTP or HTTPS.'
                );
            }

            $clientConfig['endpoint'] = rtrim($endpoint, '/');
        }

        $key = $config['key'] ?? null;
        $secret = $config['secret'] ?? null;

        if (
            ($key === null || $key === '')
            && ($secret === null || $secret === '')
        ) {
            // Allow the AWS SDK default credential provider chain.
        } elseif (
            is_string($key)
            && trim($key) !== ''
            && is_string($secret)
            && $secret !== ''
        ) {
            $clientConfig['credentials'] = [
                'key'    => trim($key),
                'secret' => $secret,
            ];
        } else {
            throw new InvalidArgumentException(
                'Both S3 access key and secret key must be configured.'
            );
        }

        $prefix = $this->normalizePrefix(
            $config['prefix'] ?? ''
        );

        $client ??= new S3Client($clientConfig);

        $adapter = new AwsS3V3Adapter(
            $client,
            trim($bucket),
            $prefix
        );

        $this->filesystem = new Filesystem($adapter);
    }

    public function writeStream(string $path, mixed $stream): void
    {
        $path = $this->normalizePath($path);

        if (! is_resource($stream)) {
            throw new InvalidArgumentException(
                'A valid stream resource is required.'
            );
        }

        $metadata = stream_get_meta_data($stream);
        $mode = $metadata['mode'] ?? '';

        if (! is_string($mode) || ! strpbrk($mode, 'r+')) {
            throw new InvalidArgumentException(
                'The supplied stream must be readable.'
            );
        }

        $this->filesystem->writeStream($path, $stream);
    }

    public function readStream(string $path): mixed
    {
        return $this->filesystem->readStream(
            $this->normalizePath($path)
        );
    }

    public function delete(string $path): void
    {
        $this->filesystem->delete(
            $this->normalizePath($path)
        );
    }

    public function exists(string $path): bool
    {
        return $this->filesystem->fileExists(
            $this->normalizePath($path)
        );
    }

    public function mimeType(string $path): string
    {
        return $this->filesystem->mimeType(
            $this->normalizePath($path)
        );
    }

    public function fileSize(string $path): int
    {
        return $this->filesystem->fileSize(
            $this->normalizePath($path)
        );
    }

    public function temporaryUrl(
        string $path,
        DateTimeInterface $expiresAt,
        array $options = []
    ): ?string {
        return $this->filesystem->temporaryUrl(
            $this->normalizePath($path),
            $expiresAt,
            $options
        );
    }

    public function localPath(string $path): ?string
    {
        $this->normalizePath($path);

        return null;
    }

    private function normalizePath(string $path): string
    {
        if (
            $path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
        ) {
            throw new InvalidArgumentException(
                'Invalid storage path.'
            );
        }

        $segments = explode('/', $path);

        foreach ($segments as $segment) {
            if (
                $segment === ''
                || $segment === '.'
                || $segment === '..'
            ) {
                throw new InvalidArgumentException(
                    'Invalid storage path segment.'
                );
            }
        }

        return implode('/', $segments);
    }

    private function normalizePrefix(mixed $prefix): string
    {
        if (! is_string($prefix)) {
            throw new InvalidArgumentException(
                'Invalid S3 storage prefix.'
            );
        }

        if ($prefix === '') {
            return '';
        }

        $prefix = trim($prefix, '/');

        if ($prefix === '') {
            return '';
        }

        return $this->normalizePath($prefix);
    }

    private function parseBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $parsed = filter_var(
                $value,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );

            if ($parsed !== null) {
                return $parsed;
            }
        }

        throw new InvalidArgumentException(
            'Invalid S3 path-style endpoint configuration.'
        );
    }
}
