<?php

if (! function_exists('theme_view')) {

    /**
     * Resolve active theme template.
     */
    function theme_view(string $template): string
    {
        $theme = config('Emun')->theme;

        return sprintf(
            'Themes/%s/%s',
            $theme,
            $template
        );
    }
}