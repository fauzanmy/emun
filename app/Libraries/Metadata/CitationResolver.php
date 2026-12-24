<?php

declare(strict_types=1);

namespace App\Libraries\Metadata;

/**
 * Builds Highwire Press citation meta tags (citation_*) for an Item.
 *
 * Only schemas with "citation": true at their root produce tags.
 * The title, at least one author and a valid date are required: when one
 * is missing, no tag is returned at all. Every other tag is printed only
 * when its field exists in the schema and has a value.
 *
 * The output may depend only on public data, because Item pages are
 * stored in the guest page cache.
 *
 * See docs/rfc/citation-metadata.md.
 */
class CitationResolver
{
	/**
	 * Standard field names and their tags, in output order.
	 *
	 * "title" is the Item title; "creators.*" are repeater subfields.
	 * citation_pdf_url is not part of this map: it comes from the files
	 * (see pdfFile()) and is always printed last.
	 */
	public const TAGS = [
		'title'                => 'citation_title',
		'creators.name'        => 'citation_author',
		'creators.affiliation' => 'citation_author_institution',
		'date_issued'          => 'citation_publication_date',
		'degree_grantor'       => 'citation_dissertation_institution',
		'abstract'             => 'citation_abstract',
		'doi'                  => 'citation_doi',
		'journal_title'        => 'citation_journal_title',
		'issn'                 => 'citation_issn',
		'volume'               => 'citation_volume',
		'issue'                => 'citation_issue',
		'firstpage'            => 'citation_firstpage',
		'lastpage'             => 'citation_lastpage',
	];

	private const DOI_PREFIXES = '~^(?:https?://doi\.org/|https://dx\.doi\.org/|doi:)~i';

	/**
	 * Resolve the citation tags of an Item.
	 *
	 * @param array<string, mixed> $schema   The Item's schema definition.
	 * @param array<string, mixed> $metadata The Item's decoded metadata.
	 * @param string|null          $pdfUrl   URL of the file chosen by pdfFile().
	 *
	 * @return list<array{name: string, content: string}>
	 */
	public function resolve(array $schema, string $title, array $metadata, ?string $pdfUrl = null): array
	{
		if (($schema['citation'] ?? false) !== true) {
			return [];
		}

		$fields = $this->indexFields($schema);

		$title   = trim($title);
		$authors = $this->authors($fields, $metadata);
		$date    = isset($fields['date_issued'])
			? $this->normalizeDate($this->scalar($metadata['date_issued'] ?? null))
			: null;

		if ($title === '' || $authors === [] || $date === null) {
			return [];
		}

		$tags = [];

		foreach (self::TAGS as $source => $tag) {
			switch ($source) {
				case 'title':
					$tags[] = $this->tag($tag, $title);
					break;

				case 'creators.name':
					array_push($tags, ...$authors);
					break;

				case 'creators.affiliation':
					// Printed right after each author, above.
					break;

				case 'date_issued':
					$tags[] = $this->tag($tag, $date);
					break;

				default:
					if (! isset($fields[$source])) {
						break;
					}

					$value = $this->scalar($metadata[$source] ?? null);

					if ($source === 'doi') {
						$value = $this->normalizeDoi($value);
					}

					if ($value !== null && $value !== '') {
						$tags[] = $this->tag($tag, $value);
					}
			}
		}

		$pdfUrl = trim((string) $pdfUrl);

		if ($pdfUrl !== '') {
			$tags[] = $this->tag('citation_pdf_url', $pdfUrl);
		}

		return $tags;
	}

	/**
	 * The full-text PDF for citation_pdf_url: the only file that is an
	 * Original, a PDF and public. With none, or more than one, there is no
	 * full text to point to. Attachments are never used.
	 *
	 * The access value is checked directly, not through decidePublic(), so
	 * the choice does not depend on who opens the page (guest page cache).
	 *
	 * @param list<array<string, mixed>> $files item_files rows of the Item.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function pdfFile(array $files): ?array
	{
		$found = array_values(array_filter(
			$files,
			static fn (mixed $file): bool => is_array($file)
				&& ($file['kind'] ?? null) === 'original'
				&& strtolower((string) ($file['mime_type'] ?? '')) === 'application/pdf'
				&& ($file['access'] ?? null) === 'public'
		));

		return count($found) === 1 ? $found[0] : null;
	}

	/**
	 * URL-safe file name for the PDF route, such as "skripsi-rina.pdf".
	 *
	 * @param array<string, mixed> $file
	 */
	public static function pdfFileName(array $file): string
	{
		$base = pathinfo((string) ($file['original_name'] ?? ''), PATHINFO_FILENAME);
		$base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($base)), '-');

		return ($base !== '' ? substr($base, 0, 100) : 'file') . '.pdf';
	}

	/**
	 * Problems in a citation schema that would leave its Items without tags,
	 * or would signal conflicting types of work.
	 *
	 * @param array<string, mixed> $schema
	 *
	 * @return list<string>
	 */
	public function schemaWarnings(array $schema): array
	{
		if (($schema['citation'] ?? false) !== true) {
			return [];
		}

		$fields   = $this->indexFields($schema);
		$warnings = [];

		if (! isset($this->subfields($fields, 'creators')['name'])) {
			$warnings[] = 'citation is true but there is no "creators" repeater with a "name" subfield.';
		}

		if (! isset($fields['date_issued'])) {
			$warnings[] = 'citation is true but there is no "date_issued" field.';
		}

		if (isset($fields['degree_grantor'], $fields['journal_title'])) {
			$warnings[] = '"degree_grantor" and "journal_title" signal conflicting types of work (thesis and journal article).';
		}

		return $warnings;
	}

	/**
	 * Normalize date_issued: YYYY, YYYY-MM (printed as the year) or
	 * YYYY-MM-DD (printed as YYYY/MM/DD). Anything else is invalid.
	 */
	public function normalizeDate(?string $value): ?string
	{
		$value = trim((string) $value);

		if (preg_match('/^\d{4}$/', $value)) {
			return $value;
		}

		if (preg_match('/^(\d{4})-(\d{2})$/', $value, $m)) {
			$month = (int) $m[2];

			return $month >= 1 && $month <= 12 ? $m[1] : null;
		}

		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
			return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
				? $m[1] . '/' . $m[2] . '/' . $m[3]
				: null;
		}

		return null;
	}

	/**
	 * Strip the doi.org URL or "doi:" prefix. The rest must start with "10.".
	 */
	public function normalizeDoi(?string $value): ?string
	{
		$value = trim((string) preg_replace(self::DOI_PREFIXES, '', trim((string) $value)));

		return str_starts_with($value, '10.') ? $value : null;
	}

	/**
	 * Author tags, each followed by its affiliation when filled in.
	 *
	 * @param array<string, array<string, mixed>> $fields
	 * @param array<string, mixed>                $metadata
	 *
	 * @return list<array{name: string, content: string}>
	 */
	private function authors(array $fields, array $metadata): array
	{
		$subfields = $this->subfields($fields, 'creators');

		if (! isset($subfields['name'])) {
			return [];
		}

		$rows = $metadata['creators'] ?? [];

		if (! is_array($rows)) {
			return [];
		}

		$withAffiliation = isset($subfields['affiliation']);
		$tags            = [];

		foreach ($rows as $row) {
			if (! is_array($row)) {
				continue;
			}

			$name = $this->scalar($row['name'] ?? null);

			// A row without a name is skipped entirely.
			if ($name === null || $name === '') {
				continue;
			}

			$tags[] = $this->tag(self::TAGS['creators.name'], $name);

			$affiliation = $withAffiliation ? $this->scalar($row['affiliation'] ?? null) : null;

			if ($affiliation !== null && $affiliation !== '') {
				$tags[] = $this->tag(self::TAGS['creators.affiliation'], $affiliation);
			}
		}

		return $tags;
	}

	/**
	 * @param array<string, mixed> $schema
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function indexFields(array $schema): array
	{
		$fields = [];

		foreach (is_array($schema['fields'] ?? null) ? $schema['fields'] : [] as $field) {
			if (is_array($field) && is_string($field['name'] ?? null)) {
				$fields[$field['name']] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Subfields of a repeater field, indexed by name.
	 *
	 * @param array<string, array<string, mixed>> $fields
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function subfields(array $fields, string $name): array
	{
		$field = $fields[$name] ?? null;

		if (! is_array($field) || ($field['type'] ?? null) !== 'repeater') {
			return [];
		}

		return $this->indexFields($field);
	}

	/**
	 * A trimmed single value, or null for arrays and other non-scalars.
	 */
	private function scalar(mixed $value): ?string
	{
		if (is_string($value)) {
			return trim($value);
		}

		if (is_int($value) || is_float($value)) {
			return (string) $value;
		}

		return null;
	}

	/**
	 * @return array{name: string, content: string}
	 */
	private function tag(string $name, string $content): array
	{
		return ['name' => $name, 'content' => $content];
	}
}
