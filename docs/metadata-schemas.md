# Metadata Schema System

This document describes the JSON-based metadata schema system used by Emun to define, validate, and render Item metadata.

The system separates metadata definitions from application code and database structure. Schema definitions are stored as JSON files, while each Item stores its metadata values as JSON in the database.

## 1. Architecture

Emun uses a hybrid file-based schema architecture:

```text
app/Schemas/
    Built-in schemas (read-only)

writable/schemas/
    Custom schemas

        ↓

Metadata Schema Manager
        ↓
Schema Validation
        ↓
Metadata Service
        ↓
Metadata Form Renderer
        ↓

items.metadata
```

There is no `metadata_schemas` database table.

Built-in schemas are part of the application. Custom schemas belong to the installation and are kept outside the application update path.

The custom schema directory can be configured through `SCHEMAS_PATH`.

## 2. Item Type and Metadata Schema

These are two independent concepts.

| Field | Purpose | Example |
|---|---|---|
| `item_type` | Identifies the digital object kind | `document`, `image`, `audio`, `video`, `dataset` |
| `metadata_schema` | Identifies the metadata structure | `general` |

`item_type` is defined by `Config\ItemTypes::$types`.

`metadata_schema` is resolved from available JSON schema files.

A document can use the `general` metadata schema. Changing its metadata schema does not automatically change its Item Type.

Do not use metadata schema keys as Item Type values.

## 3. Schema File Locations

### Built-in schemas

```text
app/Schemas/
└── general.json
```

Built-in schemas are read-only and distributed with Emun.

### Custom schemas

```text
writable/schemas/
```

Custom schema files are maintained by the repository installation and are not overwritten by normal application updates.

A schema key is derived from the JSON filename without the `.json` extension.

For example:

```text
writable/schemas/
└── thesis.json
```

The schema key is:

```text
thesis
```

Valid keys must match:

```text
^[a-z][a-z0-9_]{0,63}$
```

The key is not declared inside the JSON file.

### Duplicate keys

If a custom schema uses the same key as a built-in schema, the built-in schema takes precedence. The conflicting custom schema is ignored and the conflict is logged.

Invalid schema files are skipped and reported as warnings. A single invalid file must not prevent the application from loading other valid schemas.

## 4. Schema Definition Format

A schema is a JSON object containing its display information and field definitions.

Example:

```json
{
  "label": "Example Schema",
  "description": "Example metadata definition.",
  "version": 1,
  "active": true,
  "fields": [
    {
      "name": "title_note",
      "label": "Title Note",
      "type": "text",
      "required": false,
      "max_length": 255
    }
  ]
}
```

### Root properties

| Property | Description |
|---|---|
| `label` | Required display name |
| `description` | Optional schema description |
| `version` | Positive integer schema version |
| `active` | Whether the schema is available for new selections |
| `default_item_type` | Optional default Item Type; must exist in `Config\ItemTypes::$types` |
| `fields` | Required list of field definitions |

The schema version is a positive integer. If omitted, the application uses its default behavior.

`active` controls availability for new selections. An inactive schema may still be needed by existing Items.

### Field properties

| Property | Description |
|---|---|
| `name` | Unique field key |
| `label` | Display label |
| `type` | Field type |
| `description` | Optional help text |
| `required` | Whether a value is required when publishing |
| `options` | Allowed values for select fields |
| `multiple` | Allows multiple values for supported field types |
| `default` | Optional default value |
| `max_length` | Maximum text length |
| `min` | Minimum numeric value |
| `max` | Maximum numeric value |
| `max_items` | Maximum number of repeater entries |
| `fields` | Child field definitions for repeater |

Unknown properties are rejected by schema validation.

Field names must match the same lowercase key pattern used for schema keys and must be unique within their field group.

## 5. Supported Field Types

Emun supports these field types:

| Type | Purpose |
|---|---|
| `text` | Single-line text |
| `textarea` | Multi-line text |
| `number` | Numeric value |
| `date` | Date value |
| `select` | Selection from predefined options |
| `checkbox` | Boolean value |
| `repeater` | Repeated groups of sub-fields |

### Text

```json
{
  "name": "language",
  "label": "Language",
  "type": "text",
  "required": false,
  "max_length": 100
}
```

Text fields support `multiple: true` when a list of text values is needed.

### Textarea

```json
{
  "name": "rights",
  "label": "Rights",
  "type": "textarea",
  "required": false,
  "max_length": 10000
}
```

### Number

```json
{
  "name": "edition_number",
  "label": "Edition Number",
  "type": "number",
  "min": 1,
  "max": 100
}
```

### Date

```json
{
  "name": "date_issued",
  "label": "Date Issued",
  "type": "date"
}
```

### Select

Options may be strings:

```json
{
  "name": "language_code",
  "label": "Language",
  "type": "select",
  "options": [
    "id",
    "en",
    "ar"
  ]
}
```

Or objects containing `value` and `label`:

```json
{
  "name": "creator_type",
  "label": "Creator Type",
  "type": "select",
  "options": [
    {
      "value": "person",
      "label": "Person"
    },
    {
      "value": "organization",
      "label": "Organization"
    }
  ]
}
```

Select fields support `multiple: true`.

### Checkbox

```json
{
  "name": "featured",
  "label": "Featured",
  "type": "checkbox",
  "required": false
}
```

### Repeater

A repeater stores a list of objects with a fixed set of sub-fields.

```json
{
  "name": "creators",
  "label": "Creators",
  "type": "repeater",
  "max_items": 50,
  "fields": [
    {
      "name": "name",
      "label": "Name",
      "type": "text",
      "required": true,
      "max_length": 255
    },
    {
      "name": "type",
      "label": "Type",
      "type": "select",
      "options": [
        "person",
        "organization"
      ]
    },
    {
      "name": "role",
      "label": "Role",
      "type": "text",
      "max_length": 100
    }
  ]
}
```

Repeater sub-fields may use `text`, `textarea`, `number`, `date`, `select`, and `checkbox`. Nested repeaters are not supported.

## 6. Validation Limits

The schema validator enforces structural and size limits.

| Constraint | Limit |
|---|---:|
| Schema key length | 64 characters |
| Fields per schema | 60 |
| Select options per field | 100 |
| Repeater entries | 1–50 |
| Text `max_length` | Up to 255 |
| Textarea `max_length` | Up to 10,000 |

Additional validation rules:

- Schema label is required.
- Field name, label, and type are required.
- Duplicate field names are rejected.
- Select fields require a non-empty options list.
- Select option values must be unique.
- `multiple` is supported only by `text` and `select`.
- `min` and `max` are only valid for numeric fields.
- Default values must match their field type and allowed options.
- Repeater definitions must contain at least one valid sub-field.
- Repeater cannot contain `multiple`, `options`, or `default`.
- Arbitrary executable properties and unknown validation properties are not accepted.

Schema definitions are declarative JSON. They do not contain PHP code, callbacks, or raw CodeIgniter validation rules.

## 7. Built-in General Schema

Emun currently provides one built-in schema:

```text
general
```

It is defined in:

```text
app/Schemas/general.json
```

Its fields are:

| Field | Type | Description |
|---|---|---|
| `creators` | repeater | People or organizations responsible for the Item |
| `contributors` | repeater | People or organizations that contributed |
| `date_created` | date | Date the object was created |
| `date_issued` | date | Date the object was issued |
| `language` | text | Language of the object |
| `subjects` | text, multiple | Subject terms |
| `rights` | textarea | Rights information |
| `source` | text | Source or origin |

All fields in the current `general` schema are optional.

The `creators` and `contributors` repeaters contain:

- `name`
- `type` (`person` or `organization`)
- `role`

The `name` sub-field is required for each populated repeater entry.

## 8. Metadata Storage Behavior

Metadata values are stored in:

```text
items.metadata
```

The column stores a JSON object.

The schema definition is not stored in the Item record. The Item stores the selected schema key in `metadata_schema`.

### Merge, do not overwrite

When metadata is updated:

- Existing metadata is loaded first.
- Submitted fields are normalized and validated.
- Submitted empty values remove the corresponding key.
- Omitted fields retain their existing values.
- Unknown existing keys are preserved.

This prevents schema changes from silently deleting metadata that is no longer represented by the active form.

### Required fields

Required metadata fields are enforced when publishing an Item, not when saving a draft.

Drafts and bulk upload workflows may therefore create incomplete metadata.

### Metadata version

`metadata_version` records the schema version used when metadata was last saved. It is not a version history or audit log.

## 9. Inactive and Unknown Schemas

An inactive schema is hidden from new schema selections, but existing Items may continue to use it.

When editing an Item with an inactive schema, the current schema remains available to the edit workflow so its metadata can be preserved.

If an Item references an unknown schema:

- The original `metadata_schema` key is preserved.
- The Item can use the `general` schema as a display fallback.
- Existing metadata values are not discarded.
- An update must not silently replace the unknown schema with `general`.
- A user must explicitly select a valid active schema before changing to another schema.

Fallback behavior is for display only; it does not rewrite stored Item data.

## 10. Dashboard Integration

The Dashboard uses the Metadata Schema System in the Items create and edit workflows.

The create and edit forms receive:

- Available schemas.
- Rendered metadata forms indexed by schema key.
- The selected schema key.

Only the selected schema's form is enabled for submission.

When editing, an existing inactive schema can remain available for the current Item.

Metadata keys that are not part of the selected schema are preserved. The Dashboard can display these values separately as additional metadata.

The public theme displays metadata fields defined by the selected schema. Unknown metadata keys are not automatically exposed in the public theme.

## 11. CLI Commands

The following commands are available:

### List schemas

```bash
php spark emun:schema:list
```

Lists discovered schemas and their information.

### Check schemas

```bash
php spark emun:schema:check
```

Checks all discovered schemas and reports validation errors, conflicts, and references to missing schemas.

To check a specific schema:

```bash
php spark emun:schema:check general
```

### Delete a custom schema

```bash
php spark emun:schema:delete <key>
```

Deletion is limited to custom schemas.

The command refuses to delete a schema that is still referenced by an Item, including soft-deleted Items.

Built-in schemas cannot be deleted through this command.

## 12. Operational Guidance

When creating a custom schema:

1. Create a JSON file in `writable/schemas/`.
2. Use a valid filename as the schema key.
3. Define the schema label and fields.
4. Run the schema check command.
5. Review any validation errors or warnings.
6. Confirm that the schema appears in the Dashboard.

When modifying a schema already used by Items:

- Keep existing field names stable where possible.
- Do not assume removed fields have been deleted from stored metadata.
- Check existing Item references before deleting a schema.
- Consider the impact of changing field types and allowed options.
- Increase the schema version when the definition changes.

## 13. Related Documentation

- [Dashboard Overview](development/dashboard-overview.md)
- [Dashboard Controller Contracts](development/dashboard-controller-contracts.md)
- [Dashboard View Variables](development/dashboard-view-variables.md)
- [Architecture](architecture.md)