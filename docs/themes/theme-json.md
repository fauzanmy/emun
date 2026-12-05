# Theme Metadata (theme.json)

Every installable Emun theme must contain a UTF-8 `theme.json` file in the theme root. The Theme Manager reads this file to discover and describe the theme.

## Required fields

| Field | Type | Requirement |
|---|---|---|
| `name` | string | Required and non-empty |
| `version` | string | Required and non-empty |

## Optional fields

| Field | Type | Purpose |
|---|---|---|
| `author` | string | Theme author or maintainer |
| `description` | string | Short theme description |
| `homepage` | string | Project or documentation URL |
| `license` | string | License identifier or label |

The theme slug is derived from the containing directory name. The screenshot field is discovered from supported screenshot files in that directory; it is not required in `theme.json`.

## Example

```json
{
  "name": "Campus Repository",
  "version": "1.0.0",
  "author": "Example University",
  "description": "A theme for an academic repository.",
  "homepage": "https://example.edu",
  "license": "MIT"
}
```

## Validation behavior

The current Theme Manager ignores a theme when:

- The theme directory name contains characters outside letters, numbers, hyphens, or underscores.
- `theme.json` is missing or unreadable.
- The JSON is malformed or does not decode to an object/array.
- Either required field (`name` or `version`) is empty.

Optional metadata fields are normalized to `null` when absent. The Theme Manager does not currently enforce semantic-version syntax or validate the homepage URL.

## Related documentation

- [Theme Overview](overview.md)
- [Creating Your First Theme](creating-theme.md)
- [Theme Installer](installer.md)
