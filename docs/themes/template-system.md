# Theme Template System

Emun stores theme source templates outside the public web root:

```text
app/Views/themes/{theme-slug}/
```

The active theme is selected by the `Emun.theme` setting, with the configured `Config\\Emun::$theme` value as the fallback.

## Required theme files

A theme must provide:

- `theme.json` — valid theme metadata.
- `layout.php` — the fallback layout used when a requested template is not present.

The Theme Manager validates the metadata and theme directory before activation. The template resolver separately requires a usable layout at render time.

## Template resolution

Use the `theme_view()` helper to resolve a theme template:

```php
<?= $this->include(theme_view('partials/header')) ?>
```

The resolver follows this order within the active theme:

1. `themes/{active-theme}/{requested-template}.php`, when that file exists.
2. `themes/{active-theme}/layout.php`, otherwise.
3. Throws `RuntimeException` when neither file exists.

There is no automatic template-by-template fallback to `themes/default/`. A custom theme that needs a specific page template must include it itself or intentionally rely on its own `layout.php`.

## Layout sections and partials

A theme layout commonly defines the document shell and renders the page content section:

```php
<!doctype html>
<html lang="en">
<head>
    <?= $this->include(theme_view('partials/head')) ?>
</head>
<body>
    <?= $this->include(theme_view('partials/header')) ?>

    <?= $this->renderSection('content') ?>

    <?= $this->include(theme_view('partials/footer')) ?>
</body>
</html>
```

The page templates should extend or render through the theme's layout according to the CodeIgniter View conventions used by the theme. Keep reusable header, footer, and head markup in partials. Any partial referenced by the layout must exist in the active theme: the resolver does not fall back to a default-theme partial, and a missing partial resolves to the active layout, which can cause recursive rendering. A theme may instead keep that markup directly in its layout.

## Theme assets

Template source and assets share the theme directory, but only the `assets/` directory is published to the public web root:

```text
app/Views/themes/{slug}/assets/
        |
        | Theme activation
        v
public/themes/{slug}/
```

Use `theme_asset('css/style.css')` to build an asset URL for the active theme. Do not put PHP templates or secrets in the published assets directory.

## Related documentation

- [Theme Overview](overview.md)
- [Theme Metadata](theme-json.md)
- [Theme Asset Publishing](asset-publishing.md)
- [Theme Functions](theme-functions.md)
