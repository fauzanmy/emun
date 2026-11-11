<?php

if (! function_exists('installer_url')) {
    /**
     * Generate installation URL without relying on app.baseURL.
     */
    function installer_url(string $path = ''): string
    {
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $directory = dirname($scriptName);

        $basePath = (
            $directory === '.'
            || $directory === DIRECTORY_SEPARATOR
        )
            ? ''
            : '/' . trim(str_replace('\\', '/', $directory), '/');

        return $basePath . '/' . ltrim($path, '/');
    }
}