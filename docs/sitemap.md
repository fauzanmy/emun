# XML Sitemap

Emun generates XML sitemaps dynamically for public repository pages, collections,
Tags, and items. The sitemap endpoints are public and are registered in
`app/Config/Routes.php`, with their implementation in
`app/Controllers/Emun/SitemapController.php`.

The sitemap index is the entry point for crawlers:

```text
https://your-domain.example/sitemap.xml
```

Replace the example host with the domain of the Emun installation. If Emun is
installed below the web root, include its base path.

## Endpoints

| Endpoint | Contents |
| --- | --- |
| `/sitemap.xml` | Sitemap index linking to all child sitemaps. |
| `/sitemap-pages.xml` | Static pages. Currently contains the repository homepage. |
| `/sitemap-collections.xml` | Collections whose visibility is `public` and which have not been soft-deleted. |
| `/sitemap-tags.xml` | Tags that have at least one published Item in a public, non-deleted Collection. |
| `/sitemap-items-1.xml`, `/sitemap-items-2.xml`, ... | Published items belonging to public, non-deleted collections. |

All endpoints return XML with the `application/xml; charset=UTF-8` content type.

## Sitemap contents

### Static pages

The pages sitemap currently includes only the homepage. Its URL is generated
with `site_url('/')`. No `lastmod` value is emitted for this entry.

### Collections

The collections sitemap selects each collection's `slug` and `updated_at`.
Only collections with `visibility = public` and `deleted_at IS NULL` are
included. URLs use the public collection route:

```text
/collections/{slug}
```

### Tags

The Tag sitemap includes a Tag only when it is associated with at least one Item that satisfies all of the following conditions:

- Its status is `published`.
- The Item has not been soft-deleted.
- Its Collection has not been soft-deleted.
- Its Collection has `visibility = public`.

Tag URLs use the public Tag route:

```text
/tags/{slug}
```

The query groups by Tag and uses the latest associated Item `updated_at` value for `<lastmod>`. It is ordered by Tag ID and currently includes at most **5,000 Tags**. Tags without publicly accessible Items are omitted.

### Items

The items sitemap selects each item's `slug` and `updated_at`, and joins the
owning collection. An item is included only when all of the following are true:

- Its status is `published`.
- The item has not been soft-deleted.
- Its collection has not been soft-deleted.
- Its collection has `visibility = public`.

Item URLs use the public item route:

```text
/items/{slug}
```

Items are ordered by item ID and split into numbered sitemap files. Each file
contains at most **2,000 items**. The sitemap index counts publicly accessible
items and calculates how many item sitemap files are needed. It includes at
least `sitemap-items-1.xml`, even when there are currently no public items.

Private and internal collections, draft items, and soft-deleted records are not exposed by
these sitemap queries. Download URLs, search results, dashboard pages, and
authentication routes are not included.

## Last modification dates

Collection and item entries use their respective `updated_at` values for
`<lastmod>`.

Dates are parsed and converted to UTC, then formatted as ISO 8601:

```text
YYYY-MM-DDTHH:MM:SS+00:00
```

If a date is empty or cannot be parsed, the `<lastmod>` element is omitted.
The homepage entry does not include `<lastmod>`.

## Caching

Generated XML is cached for **900 seconds (15 minutes)**.

| Sitemap | Cache key |
| --- | --- |
| Index | `sitemap_index` |
| Pages | `sitemap_pages` |
| Collections | `sitemap_collections` |
| Tags | `sitemap_tags` |
| Item page N | `sitemap_items_N` |

Each sitemap is cached independently. After repository content changes, the
cached XML can therefore remain visible until its cache entry expires. The
current implementation does not explicitly clear sitemap cache entries when a
collection or item is changed.

## Configure robots.txt

Emun's default `public/robots.txt` contains a general crawler rule and does not
hardcode a sitemap URL. This is intentional: each installation has its own
domain and may use a subdirectory.

Add an absolute sitemap URL to the `robots.txt` served from the host root:

```text
User-agent: *
Disallow:

Sitemap: https://repository.example.org/sitemap.xml
```

Use the actual public URL of the installation. For example, when Emun is
served from a subdirectory:

```text
Sitemap: https://example.org/repository/sitemap.xml
```

The `robots.txt` file is located at the host root. For a subdirectory
installation, make sure the sitemap directive is present in the host's root
`robots.txt`, not only in a file below the application subdirectory.

Only the sitemap index needs to be declared. It links to the pages, collections,
Tags, and item sitemap files.

## SEO indexing setting

The Site Settings option `allowIndexing` controls the robots meta tag emitted
by the theme. It does not disable sitemap generation or change which public
records are selected by the sitemap controller. Review
[Site Settings](site-settings.md#seo) when changing indexing behavior.

A sitemap is a discovery mechanism; it does not make private content public.
The sitemap queries independently restrict collection and item entries to
publicly accessible records.

## Implementation reference

| Concern | Implementation |
| --- | --- |
| Routes | `app/Config/Routes.php` |
| Controller | `app/Controllers/Emun/SitemapController.php` |
| Cache lifetime | `SitemapController::CACHE_TTL` (900 seconds) |
| Item page size | `SitemapController::ITEMS_PER_SITEMAP` (2,000) |
| XML escaping | `htmlspecialchars()` with `ENT_XML1` and `ENT_QUOTES` |
| Absolute URL generation | CodeIgniter `site_url()` |

The controller builds XML responses at request time; it does not write static
sitemap files to disk.

## Related documentation

- [Site Settings](site-settings.md)
- [Deployment and Production Configuration](deployment.md)
- [Routing Conventions](development/routing-conventions.md)
