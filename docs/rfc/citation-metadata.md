# RFC: Citation Meta Tags on Item Pages

**Status:** Draft, revision 6
**Date:** 2026-12-24
**Scope:** Metadata schemas, the public Item page (`emun.items.show`), `site_head_tags()`
**References:** [Google Scholar Inclusion Guidelines](https://scholar.google.com/intl/en/scholar/inclusion.html), [Zotero: Exposing Metadata](https://www.zotero.org/support/dev/exposing_metadata)

## 1. Rules

1. A schema that should produce citation meta tags sets `"citation": true` at its root.
2. Fields that should feed the citation use the standard `name` values in section 3.
3. Every other field is free, and is ignored for citations.

Without `"citation": true`, no `citation_*` tag is printed, and every field name is free. `label` is always free.

Emun's main use is archiving undergraduate theses (*skripsi*), master's theses, and dissertations. Core renders only the required and recommended tags for that use, plus a few tags for campus journal articles. The list is short on purpose.

## 2. Example Schema

A minimal undergraduate thesis schema that produces the full set of citation tags:

```json
{
  "label": "Skripsi",
  "version": 1,
  "active": true,
  "citation": true,
  "fields": [
    {
      "name": "creators",
      "label": "Penulis",
      "type": "repeater",
      "fields": [
        { "name": "name", "label": "Nama", "type": "text", "required": true }
      ]
    },
    { "name": "date_issued", "label": "Tahun Lulus", "type": "text" },
    { "name": "degree_grantor", "label": "Perguruan Tinggi", "type": "text" },
    { "name": "nim", "label": "NIM", "type": "text" },
    { "name": "pembimbing", "label": "Pembimbing", "type": "text" }
  ]
}
```

The labels are in Indonesian, which is allowed because labels are free. `nim` (student ID) and `pembimbing` (advisor) are not standard names, so they are still stored and displayed, but never become citation tags.

A complete example is `writable/schemas/thesis.json`.

## 3. Standard Field Names

### Required

| Source | Tag |
|---|---|
| Item title | `citation_title` |
| `creators[].name` | `citation_author`, one tag per author, in the order of the work |
| `date_issued` | `citation_publication_date` |

These are the only three values Google Scholar requires. If any of them is empty or invalid for an Item, that Item gets no `citation_*` tag at all.

### Recommended and Optional

A tag is printed only when its field exists in the schema and has a value. When a field is missing from the schema, or empty for an Item, its tag is not rendered, and the other tags are still printed.

| Field | Tag | Status | For |
|---|---|---|---|
| `degree_grantor` | `citation_dissertation_institution` | Recommended | Undergraduate theses, theses, dissertations |
| Item file | `citation_pdf_url` | Strongly recommended | All. See section 5. |
| `abstract` | `citation_abstract` | Recommended | All. See the note below the table. |
| `creators[].affiliation` | `citation_author_institution`, right after its author | Optional | All |
| `doi` | `citation_doi` | Optional | All. See section 4.2. |
| `journal_title` | `citation_journal_title` | Optional | Journal articles |
| `issn` | `citation_issn` | Optional | Journal articles |
| `volume` | `citation_volume` | Optional | Journal articles |
| `issue` | `citation_issue` | Optional | Journal articles |
| `firstpage` | `citation_firstpage` | Optional | Journal articles |
| `lastpage` | `citation_lastpage` | Optional | Journal articles |

Easy to remember: `name` is the tag name without `citation_`, except for `creators`, `date_issued`, `affiliation`, and `degree_grantor`. The first two follow the `general` schema, and `degree_grantor` follows ETD-MS, the metadata standard for theses and dissertations.

The list is kept as a single map in `CitationResolver`. Supporting a new tag takes one more line.

Google Scholar does not need `citation_abstract`, but Zotero does. Without that tag, Zotero takes the abstract from `<meta name="description">`. Item pages used to fill that tag with `Site.siteDesc`, so every thesis saved to Zotero got the site description as its abstract. Item pages now print the Item's own description, or none (section 8), but `citation_abstract` is still the reliable source for the abstract.

Other tags, such as `citation_keywords`, `citation_language`, `citation_publisher`, and `citation_isbn`, are not rendered.

### Type of Work

The type of work is not written in the schema. Google Scholar and Zotero infer it from the tags that are printed:

| Printed tag | Zotero reads it as |
|---|---|
| `citation_dissertation_institution` | Thesis |
| `citation_journal_title` | Journal article |
| Neither | Journal article (Zotero's default guess) |

A thesis schema should therefore always have `degree_grantor`. Without that field, a thesis is read as a journal article.

`EmunSchemaCheck` warns when a schema has both `degree_grantor` and `journal_title`, because the two tags signal conflicting types of work.

### Output Order

Title, authors (each followed by its affiliation), date, institution, abstract, then the other tags in table order, and `citation_pdf_url` last.

## 4. Value Normalization

### 4.1 Date

| `date_issued` value | Output |
|---|---|
| `1998` | `1998` |
| `2024-05` | `2024` |
| `2026-12-20` | `2026/12/20` |
| `ca. 1998`, `t.t.`, `2024-02-30`, empty | Invalid |

The Scholar guidelines ask for a full date when available, or the year alone otherwise. `YYYY-MM` is therefore printed as the year. An approximate date is never turned into an exact one.

`date_issued` is the date the work was published or approved, not the date the Item was added to Emun.

The field type should be `text`, because many theses have only a year, while the `date` type requires a full date (`YYYY-MM-DD`).

### 4.2 DOI

The prefixes `https://doi.org/`, `http://doi.org/`, `https://dx.doi.org/`, and `doi:` are removed, case-insensitively. The remaining value must start with `10.`. Otherwise the `citation_doi` tag is skipped.

### 4.3 Other Values

Other values are printed as they are, after `trim()`. Author names are never reversed or reformatted.

## 5. PDF

`citation_pdf_url` is taken from the Item's files automatically, and only when **exactly one** PDF meets every condition:

- `kind` = `original`
- `mime_type` = `application/pdf`
- `access` = `public`

An `attachment` file is **never** considered, even when it is a PDF. An attachment can be a form, supporting data, or another document that is not the main work, and core never infers "full text" from the extension or MIME type alone. A campus that wants `citation_pdf_url` must upload the full-text PDF as **Original**, and other files as **Attachment**.

An `original` file that is not a PDF, such as the cover image used for the thumbnail, is never selected, because its MIME type is not `application/pdf`.

`decidePublic()` alone is not enough, because it also returns `allow` for an `authenticated` file when the visitor is signed in. Checking `access` directly makes the output independent of who opens the page, so the page stays safe in the guest page cache.

When there is more than one public `original` PDF, the tag is skipped, because core cannot tell which one is the full text. This happens, for example, when every chapter of a thesis is uploaded as Original. A campus that splits theses by chapter should upload the chapters as Attachment. The Scholar guidelines state that different sections of one work in separate files cannot be indexed yet, so such a thesis still gets the other tags, without `citation_pdf_url`.

Scholar requires the PDF to be in the same subdirectory as the abstract page, which calls for an alias route:

```text
/items/{slug}/files/{fileId}/{file-name}.pdf
```

The route uses the same access checks as `/download/{fileId}` and makes sure the file belongs to that Item. On an S3 disk, downloads currently redirect to a temporary URL (5 minutes) on another domain. Whether Scholar accepts that is unknown and must be tested.

The Scholar guidelines also say that documents larger than 5 MB, such as long dissertations, should be uploaded to Google Book Search. Emun does not limit the PDF size, but the documentation records this limit.

## 6. Example Output

An undergraduate thesis with one public Original PDF:

```html
<meta name="citation_title" content="Sistem Rekomendasi Buku Berbasis Collaborative Filtering">
<meta name="citation_author" content="Lestari, Rina">
<meta name="citation_publication_date" content="2026">
<meta name="citation_dissertation_institution" content="Universitas Contoh">
<meta name="citation_pdf_url" content="https://repo.contoh.ac.id/items/sistem-rekomendasi-buku/files/42/skripsi.pdf">
```

## 7. Changes

### Phase 1: Citation Tags

| Component | Change |
|---|---|
| `app/Libraries/Metadata/SchemaValidator.php` | Accepts the `citation` root key, which must be a boolean |
| `app/Libraries/Metadata/CitationResolver.php` (new) | Maps fields to tags and applies the normalization in section 4. Returns a list of tags, or an empty list |
| `app/Controllers/Emun/ItemController.php` | Fills `$seo['citation']` |
| `app/Helpers/site_helper.php` | `site_head_tags()` prints `$seo['citation']` with `esc()` |
| `app/Commands/EmunSchemaCheck.php` | Warns when `citation: true` but `creators` (with a `name` subfield) or `date_issued` is missing, and when `degree_grantor` and `journal_title` are both present |
| `writable/schemas/thesis.json` | Adds `"citation": true` |
| `docs/metadata-schemas.md` | The marker, the standard field names, and the PDF rules in section 5 |
| File kinds list in `docs/architecture.md` | The PDF rules in section 5: only a single public Original PDF becomes `citation_pdf_url`, Attachment is never used, and chapter PDFs should be uploaded as Attachment |

Example schemas shipped with Emun must use these standard names. There is no new database column, UI, or setting.

### Phase 2: PDF

The alias route, `citation_pdf_url`, and S3 testing.

## 8. Out of Scope

- Alternative field names, or mapping of field names.
- Tags outside the list in section 3.
- The `meta description` and `og:description` fix on Item pages. It was done separately, before Phase 1: both come from `items.description`, and are not printed at all when it is empty, with no fallback to `Site.siteDesc`.
- OAI-PMH, Dublin Core tags, and JSON-LD.
- Moving the abstract in the default theme. Other themes can place it as they see fit.
- Any guarantee of indexing. The tags only help Scholar read the data. Scholar also requires the abstract to be visible on the page, which is the theme's concern.

## 9. Decisions

| Topic | Decision |
|---|---|
| Marker | `"citation": true` at the schema root |
| Main use | Undergraduate theses, theses, and dissertations |
| Required tags | Title, authors, date. `citation_journal_title` is not required. |
| Theses | `degree_grantor` becomes `citation_dissertation_institution` |
| Abstract | `abstract` becomes `citation_abstract`, for Zotero |
| Affiliation | Rendered only when filled in |
| Date | `YYYY`, `YYYY-MM` (printed as the year), and `YYYY-MM-DD` |
| DOI | URL prefixes and `doi:` are removed |
| PDF | Exactly one `original` PDF with `access` = `public`. `attachment` is never used. This rule must be documented. |
| Abstract in the default theme | Unchanged |

## 10. Testing

- **Marker:** `true`, `false`, missing, and not a boolean.
- **Required:** an empty title, author, or date produces zero tags.
- **Authors:** order, an empty affiliation (only `citation_author_institution` is skipped), and a row without a name (skipped entirely).
- **Date:** every row of the table in section 4.1.
- **DOI:** every prefix in section 4.2, upper case, and a value that does not start with `10.`.
- **Recommended and optional:** a field that is missing from the schema, or empty, produces no tag, while the other tags are still printed. A field outside the list never produces a tag.
- **Schema check:** warnings for a missing required field, and for `degree_grantor` together with `journal_title`.
- **Output:** tag order and HTML escaping.
- **PDF (Phase 2):** zero, one, and several public Original PDFs. An Attachment PDF is never used, even when it is the only one. An Original image (the cover) is never selected. `authenticated` and `private` files never appear, even for a signed-in visitor.
- **Manual:** Zotero Connector on one undergraduate thesis (it must be read as a thesis) and one journal article.
