# Coding Standards

This document defines the coding standards, architectural principles, and development conventions used throughout Emun.

The purpose of these standards is to ensure that all code remains:

* Consistent
* Predictable
* Readable
* Maintainable

These standards apply to all modules, themes, controllers, services, views, and future extensions.

---

# Philosophy

Emun follows a simple principle:

> Simple to start, flexible to grow.

Code should prioritize:

* Clarity over cleverness
* Consistency over personal preference
* Maintainability over short-term convenience

The goal is not to write the shortest code.

The goal is to write code that remains understandable years later.

---

# General Principles

Prefer:

```text
Simple Code
        ↓
Predictable Code
        ↓
Maintainable Code
```

Avoid:

```text
Magic
Hidden Logic
Over-Engineering
```

---

# Framework Conventions

Emun follows native CodeIgniter conventions whenever possible.

Prefer:

```php
service()
config()
model()
route_to()
```

Avoid introducing custom abstractions unless there is a clear benefit.

---

# Route Rules

Route names are the source of truth.

Good:

```php
route_to('themes.index')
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
redirect('/dash/themes');
```

Hardcoded URLs should be avoided.

---

# Controller Rules

Controllers should remain thin.

Controllers may:

* Validate requests
* Load services
* Load models
* Prepare view data
* Return responses

Controllers should not:

* Contain business logic
* Manipulate files extensively
* Execute complex workflows

Good:

```php
$themes = $themeManager->getThemes();

return view(
    'dashboard/themes/index',
    [
        'themes' => $themes,
    ]
);
```

Business logic belongs elsewhere.

---

# Service Rules

Business logic belongs inside services or libraries.

Examples:

```text
ThemeManager
SearchService
MetadataService
```

Services should be reusable.

A service should work equally well from:

* Controllers
* CLI Commands
* Future REST APIs

---

# Model Rules

Models should focus on data access.

Models may:

* Query data
* Save data
* Delete data

Models should not:

* Render output
* Manage files
* Handle UI logic

---

# View Rules

Views should only render data.

Views may:

* Render HTML
* Render forms
* Display data

Views should not:

* Execute SQL
* Modify files
* Perform business logic

Bad:

```php
$themeManager->deleteTheme(
    $slug
);
```

inside a view.

---

# Output Escaping

User-controlled content must be escaped.

Good:

```php
<?= esc($theme['name']) ?>
```

Bad:

```php
<?= $theme['name'] ?>
```

Escape by default.

---

# CSRF Protection

All forms must include:

```php
<?= csrf_field() ?>
```

unless there is a documented reason not to.

---

# Naming Conventions

Names should be descriptive.

Good:

```php
$activeTheme

$collections

$metadataProfile
```

Bad:

```php
$data

$obj

$tmp
```

Avoid generic variable names.

---

# Singular and Plural Naming

Single object:

```php
$theme
```

Collection:

```php
$themes
```

Single item:

```php
$item
```

Collection:

```php
$items
```

Maintain consistency.

---

# File Organization

Files should be organized by responsibility.

Example:

```text
Controllers/
Models/
Libraries/
Services/
Views/
```

Avoid mixing responsibilities.

---

# Dashboard View Rules

All dashboard pages must extend:

```php
dashboard/baseof
```

Example:

```php
<?= $this->extend(
    'dashboard/baseof'
) ?>
```

Do not bypass the dashboard layout.

---

# Theme Architecture Rules

Frontend themes belong in:

```text
app/Views/themes/
```

Theme assets belong in:

```text
app/Views/themes/{theme}/assets/
```

Published assets belong in:

```text
public/themes/{theme}/
```

Only assets may be published.

Templates must remain private.

---

# Route-Based Navigation

Dashboard navigation should use route names.

Good:

```php
route_to('dashboard')
```

Bad:

```php
'/dash'
```

Menus should store route names rather than URLs.

---

# Documentation Requirements

New features should be documented.

At minimum:

* Purpose
* Architecture
* Controller contract
* View variables
* Routing

Documentation should evolve together with the code.

---

# Code Comments

Comments should explain intent.

Good:

```php
/**
 * Publish theme assets
 * to the public directory.
 */
```

Bad:

```php
// loop
foreach (...)
```

Do not comment obvious code.

Comment decisions and reasoning.

---

# Language Rules

Code comments should be written in English.

Examples:

Good:

```php
/**
 * Activate a theme.
 */
```

Bad:

```php
/**
 * Aktifkan tema.
 */
```

Documentation may be written in any language, but source code comments should remain English.

---

# DocBlock Style

Use CodeIgniter-style documentation blocks.

Preferred:

```php
/**
 * --------------------------------------------------------------------------
 * Publish Theme Assets
 * --------------------------------------------------------------------------
 *
 * Copies theme assets from the source theme directory
 * to the public assets directory.
 */
```

Avoid minimal docblocks that provide no useful information.

---

# File Path Documentation

When proposing code changes, always identify the target file.

Preferred format:

```text
File

app/Libraries/Themes/ThemeManager.php

Action

Modified
```

Then show the code.

Never provide code without specifying its location.

---

# Code Review Format

Recommended structure:

```text
File
Action
Reason
Code
```

Example:

```text
File

app/Libraries/Themes/ThemeManager.php

Action

Modified

Reason

Prevent path traversal attacks.
```

Then provide the code.

---

# Git Commit Messages

Commit messages should be descriptive.

Preferred:

```text
feat(theme): add theme package installer

fix(theme): validate theme metadata

refactor(search): simplify search filters

docs(theme): add installer documentation

chore(git): ignore development themes
```

Avoid:

```text
update
fix bug
change code
```

---

# Security Principles

Validate before processing.

Examples:

* File uploads
* Theme uploads
* Route parameters
* Metadata

Follow:

```text
Validate
        ↓
Process
        ↓
Persist
```

Never process unvalidated input.

---

# Backward Compatibility

Prefer extending existing contracts.

Avoid breaking:

* Route names
* View contracts
* Theme structures
* Public URLs

Stability is a feature.

---

# Preferred Architecture

Emun follows:

```text
Routes
        ↓
Controllers
        ↓
Services
        ↓
Models
        ↓
Database
```

and:

```text
Controller
        ↓
View Contract
        ↓
View
```

This separation should remain clear.

---

# Development Checklist

Before merging a feature:

* Route names used
* No hardcoded URLs
* Controller remains thin
* Business logic in services
* Views only render data
* Output escaped
* CSRF enabled
* DocBlocks added
* Documentation updated

If all checks pass, the code is compatible with Emun standards.

---

# Summary

The Emun coding style is built around:

```text
Consistency
        ↓
Predictability
        ↓
Maintainability
```

Core principles:

```text
Named Routes
        ↓
Thin Controllers
        ↓
Reusable Services
        ↓
Simple Views
        ↓
CodeIgniter Conventions
        ↓
Documentation First
```

Following these standards ensures that Emun remains approachable for new contributors while staying maintainable as the project grows.
