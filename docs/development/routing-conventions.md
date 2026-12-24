# Routing Conventions

This document defines the routing standards, naming conventions, and navigation rules used throughout Emun.

The goal is to ensure that routes remain predictable, maintainable, and independent from URL structure changes.

---

# Philosophy

Emun follows a simple routing principle:

> Route names are the source of truth.

Application code should reference route names rather than hardcoded URLs.

Use `url_to()` when generating absolute URLs for links and form actions in views and theme templates.

Good:

```php
url_to('themes.index')
```

Good:

```php
return redirect()
    ->route('themes.index');
```

Bad:

```php
'/dash/themes'
```

Bad:

```php
return redirect('/dash/themes');
```

URLs may change.

Route names should remain stable.

---

# Why Route Names Matter

Hardcoded URLs create hidden dependencies.

Example:

```php
<a href="/dash/themes">
```

If the route changes:

```text
/dash/themes
        ↓
/dashboard/themes
```

every hardcoded URL must be updated.

Using route names:

```php
url_to('themes.index')
```

requires only a route definition update.

---

# Route Categories

Emun routes are organized into two primary categories:

```text
Public Routes
Dashboard Routes
```

---

# Public Routes

Purpose:

Repository discovery and public access.

Examples:

```text
/
```

Repository homepage.

```text
/collections/{slug}
```

Collection page.

```text
/items/{slug}
```

Item page.

```text
/search
```

Search page.

```text
/download/{id}
```

File download.

```text
/items/{slug}/files/{fileId}/{file-name}.pdf
```

Item PDF shown inline, used as `citation_pdf_url`.

Public routes should not require authentication.

---

# Dashboard Routes

Purpose:

Repository administration.

Base prefix:

```text
/dash
```

Examples:

```text
/dash
/dash/collections
/dash/items
/dash/files
/dash/themes
/dash/settings
```

Dashboard routes should require authentication.

---

# Route Naming Standard

Route names should follow:

```text
resource.action
```

Pattern:

```text
themes.index
themes.install
themes.activate
themes.delete
```

This structure remains readable and predictable.

---

# Standard Actions

Recommended actions:

```text
index
create
store
edit
update
delete
show
```

Example:

```text
collections.index
collections.create
collections.store
collections.edit
collections.update
collections.delete
```

---

# Dashboard Module Examples

## Collections

```text
collections.index
collections.create
collections.store
collections.edit
collections.update
collections.delete
```

---

## Items

```text
items.index
items.create
items.store
items.edit
items.update
items.delete
```

---

## Files

```text
files.index
files.upload
files.download
files.delete
```

---

## Themes

```text
themes.index
themes.install
themes.activate
themes.delete
themes.screenshot
```

---

## Settings

`````text
dashboard.settings.index
dashboard.settings.save
`````

Settings are saved one group at a time with `POST /dash/settings/{group}`. The route names carry the `dashboard.` prefix, as the Items and Collections routes do. See [Site Settings](../site-settings.md#routing).
---

# Route Definition Examples

Recommended:

```php
$routes->get(
    'themes',
    'ThemeController::index',
    [
        'as' => 'themes.index',
    ]
);
```

---

# Navigation Rules

All navigation links in views and theme templates must use named routes with `url_to()`.

Good:

```php
<a href="<?= url_to('themes.index') ?>">
    Themes
</a>
```

Bad:

```php
<a href="<?= route_to('themes.index') ?>">
    Themes
</a>
```

Bad:

```php
<a href="/dash/themes">
    Themes
</a>
```

`url_to()` generates an absolute URL using the configured `app.baseURL`.

This ensures that navigation works correctly across different installation environments, including:

- Local development.
- Subdirectory installations.
- Production deployments.

Never hardcode application domains or installation paths in views or theme templates.

---

# Redirect Rules

Always prefer:

```php
return redirect()
    ->route(
        'themes.index'
    );
```

Bad:

```php
return redirect(
    '/dash/themes'
);
```

Route-based redirects remain stable when URLs change.

`redirect()->route()` cannot append a URL fragment. When a redirect must target a fragment (for example `#general` after saving a settings tab), build the URL from the named route:

```php
return redirect()->to(url_to('dashboard.settings.index') . '#general');
```

---

# Dashboard Menu Rules

Dashboard menus should store route names rather than hardcoded URLs.

Recommended:

```php
$menus = [
    [
        'label' => 'Themes',
        'route' => 'themes.index',
    ],
];
```

Render:

```php
url_to($menu['route'])
```

This keeps menus independent from URL structures and ensures that generated links respect the configured application base URL.

---

# Route Parameters

Prefer meaningful parameter names.

Good:

```php
(:segment)
```

for slugs.

Example:

```text
/items/the-impact-of-ai
```

---

Prefer explicit identifiers:

```php
(:num)
```

for numeric IDs.

Example:

```text
/download/12
```

When a segment selects from a fixed set (for example the settings group in `/dash/settings/{group}`), the controller must validate it against a whitelist and return a 404 for unknown values.

---

# Slug-Based Routing

Public repository pages should prefer slugs.

Good:

```text
/items/the-impact-of-ai
```

Bad:

```text
/items/42
```

Slugs improve:

* Readability
* SEO
* Sharing
* User experience

---

# Route Grouping

Dashboard routes should be grouped.

Example:

```php
$routes->group(
    'dash',
    [
        'filter' => 'session',
    ],
    static function ($routes) {

    }
);
```

Benefits:

* Shared authentication
* Cleaner route files
* Easier maintenance

---

# Route Filters

Dashboard routes should be protected.

Example:

```php
[
    'filter' => 'session'
]
```

Future modules may use:

```text
authentication
authorization
permissions
```

depending on requirements.

---

# Public URL Stability

Public URLs should remain stable whenever possible.

Avoid changing:

```text
/items/{slug}
/collections/{slug}
/search
```

unless absolutely necessary.

Public URLs may be bookmarked, indexed, or shared externally.

---

# Route Naming Stability

Route names are internal APIs.

Once introduced:

```text
themes.index
```

should remain stable.

Changing route names may break:

* Views
* Controllers
* Menus
* Redirects
* Future extensions

Only change route names when necessary.

---

# Future Modules

Future modules should follow the same conventions.

Examples:

```text
activity.index

tags.index
tags.create
tags.update

metadata-profiles.index
metadata-profiles.create

updates.index
updates.check
updates.install
```

The naming pattern should remain consistent.

---

# Common Mistakes

Avoid:

```php
site_url('/dash/themes')
```

when a named route exists.

Avoid:

```php
route_to('themes.index')
```

for links and form actions in views or theme templates. Use `url_to()` instead.

Avoid:

```php
redirect('/dash/themes')
```

when a named route exists.

Avoid:

```php
<a href="/dash/themes">
```

inside views.

Avoid:

```php
window.location = '/dash/themes';
```

inside JavaScript.

Instead, pass route-generated URLs from PHP to JavaScript when navigation is required.

Use `base_url()` for public assets such as CSS, JavaScript, images, and fonts.

Use `url_to()` for named application routes.

`redirect()->route()` remains the recommended approach for route-based redirects.

---

# Development Checklist

Before creating a new route:

* Route name defined
* Route grouped correctly
* Authentication applied
* URL follows conventions
* Navigation uses route names
* Redirects use route names
* Parameters documented
* Views and theme navigation use `url_to()`
* Public assets use `base_url()`

If all requirements are met, the route is compatible with the Emun routing architecture.

---

# Summary

Emun treats route names as the primary navigation layer.

Architecture:

```text
Route Name
        ↓
Route Definition
        ↓
Generated URL
        ↓
Navigation
```

Core principles:

```text
Named Routes
        ↓
No Hardcoded URLs
        ↓
Route-Based Redirects
        ↓
Stable Navigation
```

Following these conventions keeps routing predictable and allows URL structures to evolve without breaking the application.
