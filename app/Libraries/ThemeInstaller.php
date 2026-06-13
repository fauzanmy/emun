<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use ZipArchive;

/**
 * Install themes from ZIP packages.
 */
class ThemeInstaller
{
    /**
     * Theme destination path.
     */
    protected string $themePath;

    public function __construct()
    {
        $this->themePath = APPPATH . 'Views/themes/';
    }

    /**
     * Install theme package.
     */
    public function install(
        UploadedFile $file
    ): bool {
        if (! $file->isValid()) {
            return false;
        }

        if (
            strtolower(
                $file->getExtension()
            ) !== 'zip'
        ) {
            return false;
        }

        $tempFile = $file->getTempName();

        $zip = new ZipArchive();

        if (
            $zip->open($tempFile)
            !== true
        ) {
            return false;
        }

        $themeRoot = $this->findThemeRoot(
            $zip
        );

        if ($themeRoot === null) {
            $zip->close();

            return false;
        }

        $themeJson = $zip->getFromName(
            $themeRoot . 'theme.json'
        );

        if ($themeJson === false) {
            $zip->close();

            return false;
        }

        $metadata = json_decode(
            $themeJson,
            true
        );

        if (! is_array($metadata)) {
            $zip->close();

            return false;
        }

        if (
            empty($metadata['name']) ||
            empty($metadata['version'])
        ) {
            $zip->close();

            return false;
        }

        $slug = rtrim(
            basename($themeRoot),
            '/'
        );

        if (! $this->isValidSlug($slug)) {
            $zip->close();

            return false;
        }

        $destination = $this->themePath . $slug;

        if (is_dir($destination)) {
            $zip->close();

            return false;
        }

        $zip->extractTo(
            $this->themePath
        );

        $zip->close();

        return true;
    }

    /**
     * Locate theme root directory.
     */
    protected function findThemeRoot(
        ZipArchive $zip
    ): ?string {
        for (
            $i = 0;
            $i < $zip->numFiles;
            $i++
        ) {
            $name = $zip->getNameIndex($i);

            if (
                str_ends_with(
                    $name,
                    '/theme.json'
                )
            ) {
                return dirname($name)
                    . '/';
            }
        }

        return null;
    }

    /**
     * Validate theme slug.
     */
    protected function isValidSlug(
        string $slug
    ): bool {
        return (bool) preg_match(
            '/^[a-zA-Z0-9_-]+$/',
            $slug
        );
    }
}