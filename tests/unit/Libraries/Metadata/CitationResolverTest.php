<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Metadata;

use App\Libraries\Metadata\CitationResolver;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class CitationResolverTest extends CIUnitTestCase
{
	/**
	 * A citation schema with every standard field, plus a free one.
	 *
	 * @param list<string> $without Field names to leave out.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(array $without = [], bool $citation = true): array
	{
		$text = static fn (string $name): array => ['name' => $name, 'label' => $name, 'type' => 'text'];

		$fields = [
			[
				'name'   => 'creators',
				'label'  => 'Authors',
				'type'   => 'repeater',
				'fields' => [$text('name'), $text('affiliation')],
			],
			$text('date_issued'),
			$text('degree_grantor'),
			['name' => 'abstract', 'label' => 'Abstract', 'type' => 'textarea'],
			$text('doi'),
			$text('journal_title'),
			$text('issn'),
			['name' => 'volume', 'label' => 'Volume', 'type' => 'number'],
			$text('issue'),
			$text('firstpage'),
			$text('lastpage'),
			$text('keywords'),
		];

		$fields = array_values(array_filter(
			$fields,
			static fn (array $field): bool => ! in_array($field['name'], $without, true)
		));

		return ['label' => 'Test', 'citation' => $citation, 'fields' => $fields];
	}

	/** @return array<string, mixed> */
	private function metadata(array $overrides = []): array
	{
		return array_merge([
			'creators'    => [['name' => 'Lestari, Rina']],
			'date_issued' => '2026',
		], $overrides);
	}

	/**
	 * @return list<array{name: string, content: string}>
	 */
	private function resolve(array $metadata, ?array $schema = null, string $title = 'A Title', ?string $pdfUrl = null): array
	{
		return (new CitationResolver())->resolve($schema ?? $this->schema(), $title, $metadata, $pdfUrl);
	}

	/** @return array<string, string> tag name => content of the first match */
	private function byName(array $tags): array
	{
		$result = [];

		foreach ($tags as $tag) {
			$result[$tag['name']] ??= $tag['content'];
		}

		return $result;
	}

	// ------------------------------------------------------------------
	// Marker and required fields
	// ------------------------------------------------------------------

	public function testMinimalItemGetsTheThreeRequiredTags(): void
	{
		$this->assertSame([
			['name' => 'citation_title', 'content' => 'A Title'],
			['name' => 'citation_author', 'content' => 'Lestari, Rina'],
			['name' => 'citation_publication_date', 'content' => '2026'],
		], $this->resolve($this->metadata()));
	}

	public function testSchemaWithoutTheMarkerGetsNoTags(): void
	{
		$schema = $this->schema();

		$this->assertSame([], $this->resolve($this->metadata(), $this->schema([], false)));

		unset($schema['citation']);
		$this->assertSame([], $this->resolve($this->metadata(), $schema));

		$schema['citation'] = 'true';
		$this->assertSame([], $this->resolve($this->metadata(), $schema));
	}

	/**
	 * @dataProvider provideMissingRequired
	 */
	public function testAMissingRequiredValueGivesNoTagsAtAll(array $metadata, string $title): void
	{
		$this->assertSame([], $this->resolve($metadata + ['degree_grantor' => 'Universitas Contoh'], null, $title));
	}

	/** @return array<string, array{array<string, mixed>, string}> */
	public static function provideMissingRequired(): array
	{
		$ok = ['creators' => [['name' => 'A']], 'date_issued' => '2026'];

		return [
			'empty title'        => [$ok, '   '],
			'no creators'        => [['date_issued' => '2026'], 'T'],
			'only blank names'   => [['creators' => [['name' => ' '], ['affiliation' => 'X']], 'date_issued' => '2026'], 'T'],
			'creators not list'  => [['creators' => 'A', 'date_issued' => '2026'], 'T'],
			'no date'            => [['creators' => [['name' => 'A']]], 'T'],
			'invalid date'       => [['creators' => [['name' => 'A']], 'date_issued' => 't.t.'], 'T'],
		];
	}

	public function testRequiredFieldsMustExistInTheSchema(): void
	{
		$this->assertSame([], $this->resolve($this->metadata(), $this->schema(['date_issued'])));
		$this->assertSame([], $this->resolve($this->metadata(), $this->schema(['creators'])));
	}

	public function testTitleIsTrimmed(): void
	{
		$this->assertSame('A Title', $this->byName($this->resolve($this->metadata(), null, "  A Title \n"))['citation_title']);
	}

	// ------------------------------------------------------------------
	// Authors
	// ------------------------------------------------------------------

	public function testAuthorsKeepTheirOrderAndAffiliationFollowsItsAuthor(): void
	{
		$tags = $this->resolve($this->metadata(['creators' => [
			['name' => 'Second, B', 'affiliation' => 'Univ B'],
			['name' => 'First, A', 'affiliation' => '  '],
			['affiliation' => 'Orphan'],
			['name' => ' Third, C '],
		]]));

		$this->assertSame([
			['name' => 'citation_title', 'content' => 'A Title'],
			['name' => 'citation_author', 'content' => 'Second, B'],
			['name' => 'citation_author_institution', 'content' => 'Univ B'],
			['name' => 'citation_author', 'content' => 'First, A'],
			['name' => 'citation_author', 'content' => 'Third, C'],
			['name' => 'citation_publication_date', 'content' => '2026'],
		], $tags);
	}

	public function testAuthorNamesAreNotReformatted(): void
	{
		$tags = $this->resolve($this->metadata(['creators' => [['name' => 'Rina Lestari']]]));

		$this->assertSame('Rina Lestari', $this->byName($tags)['citation_author']);
	}

	public function testAffiliationIsIgnoredWhenTheSchemaHasNoSuchSubfield(): void
	{
		$schema                        = $this->schema();
		$schema['fields'][0]['fields'] = [['name' => 'name', 'label' => 'Name', 'type' => 'text']];

		$tags = $this->resolve($this->metadata(['creators' => [['name' => 'A', 'affiliation' => 'U']]]), $schema);

		$this->assertArrayNotHasKey('citation_author_institution', $this->byName($tags));
	}

	// ------------------------------------------------------------------
	// Date
	// ------------------------------------------------------------------

	/**
	 * @dataProvider provideDates
	 */
	public function testDateNormalization(mixed $value, ?string $expected): void
	{
		$tags = $this->resolve($this->metadata(['date_issued' => $value]));

		if ($expected === null) {
			$this->assertSame([], $tags);

			return;
		}

		$this->assertSame($expected, $this->byName($tags)['citation_publication_date']);
	}

	/** @return array<string, array{mixed, ?string}> */
	public static function provideDates(): array
	{
		return [
			'year'              => ['1998', '1998'],
			'year with spaces'  => [' 1998 ', '1998'],
			'year as number'    => [1998, '1998'],
			'year and month'    => ['2024-05', '2024'],
			'full date'         => ['2026-12-20', '2026/12/20'],
			'approximate'       => ['ca. 1998', null],
			'unknown'           => ['t.t.', null],
			'impossible day'    => ['2024-02-30', null],
			'impossible month'  => ['2024-13', null],
			'empty'             => ['', null],
			'slashes'           => ['2026/12/20', null],
			'list'              => [['2026'], null],
		];
	}

	// ------------------------------------------------------------------
	// DOI
	// ------------------------------------------------------------------

	/**
	 * @dataProvider provideDois
	 */
	public function testDoiNormalization(string $value, ?string $expected): void
	{
		$tags = $this->byName($this->resolve($this->metadata(['doi' => $value])));

		if ($expected === null) {
			$this->assertArrayNotHasKey('citation_doi', $tags);
			$this->assertArrayHasKey('citation_title', $tags);

			return;
		}

		$this->assertSame($expected, $tags['citation_doi']);
	}

	/** @return array<string, array{string, ?string}> */
	public static function provideDois(): array
	{
		return [
			'bare'          => ['10.1234/abc', '10.1234/abc'],
			'https'         => ['https://doi.org/10.1234/abc', '10.1234/abc'],
			'http'          => ['http://doi.org/10.1234/abc', '10.1234/abc'],
			'dx'            => ['https://dx.doi.org/10.1234/abc', '10.1234/abc'],
			'doi colon'     => ['doi:10.1234/abc', '10.1234/abc'],
			'doi space'     => ['doi: 10.1234/abc', '10.1234/abc'],
			'upper case'    => ['HTTPS://DOI.ORG/10.1234/ABC', '10.1234/ABC'],
			'upper doi'     => ['DOI:10.1234/abc', '10.1234/abc'],
			'trimmed'       => ['  10.1234/abc ', '10.1234/abc'],
			'not 10.'       => ['11.1234/abc', null],
			'other site'    => ['https://example.org/10.1234/abc', null],
			'empty'         => ['', null],
		];
	}

	// ------------------------------------------------------------------
	// Recommended and optional fields, order
	// ------------------------------------------------------------------

	public function testAllTagsComeInTheDocumentedOrder(): void
	{
		$tags = $this->resolve($this->metadata([
			'creators'       => [['name' => 'A', 'affiliation' => 'U'], ['name' => 'B']],
			'lastpage'       => '20',
			'firstpage'      => '10',
			'issue'          => '2',
			'volume'         => 7,
			'issn'           => '1234-5678',
			'journal_title'  => 'Jurnal',
			'doi'            => 'doi:10.1/x',
			'abstract'       => "  Line one.\nLine two.  ",
			'degree_grantor' => ' Universitas Contoh ',
			'keywords'       => 'ignored',
		]));

		$this->assertSame([
			['name' => 'citation_title', 'content' => 'A Title'],
			['name' => 'citation_author', 'content' => 'A'],
			['name' => 'citation_author_institution', 'content' => 'U'],
			['name' => 'citation_author', 'content' => 'B'],
			['name' => 'citation_publication_date', 'content' => '2026'],
			['name' => 'citation_dissertation_institution', 'content' => 'Universitas Contoh'],
			['name' => 'citation_abstract', 'content' => "Line one.\nLine two."],
			['name' => 'citation_doi', 'content' => '10.1/x'],
			['name' => 'citation_journal_title', 'content' => 'Jurnal'],
			['name' => 'citation_issn', 'content' => '1234-5678'],
			['name' => 'citation_volume', 'content' => '7'],
			['name' => 'citation_issue', 'content' => '2'],
			['name' => 'citation_firstpage', 'content' => '10'],
			['name' => 'citation_lastpage', 'content' => '20'],
		], $tags);
	}

	public function testEmptyOptionalFieldsAreSkippedAndTheRestIsPrinted(): void
	{
		$tags = $this->byName($this->resolve($this->metadata([
			'degree_grantor' => '  ',
			'abstract'       => '',
			'issn'           => ['1234-5678'],
			'volume'         => '3',
		])));

		$this->assertSame(
			['citation_title', 'citation_author', 'citation_publication_date', 'citation_volume'],
			array_keys($tags)
		);
	}

	public function testFieldMissingFromTheSchemaGivesNoTagEvenWithAStoredValue(): void
	{
		$tags = $this->byName($this->resolve(
			$this->metadata(['degree_grantor' => 'U', 'abstract' => 'Abs']),
			$this->schema(['degree_grantor'])
		));

		$this->assertArrayNotHasKey('citation_dissertation_institution', $tags);
		$this->assertSame('Abs', $tags['citation_abstract']);
	}

	public function testFieldsOutsideTheMapNeverProduceATag(): void
	{
		$tags = $this->resolve($this->metadata(['keywords' => 'x', 'nim' => '123', 'language' => 'id']));

		foreach ($tags as $tag) {
			$this->assertContains($tag['name'], CitationResolver::TAGS);
		}

		$this->assertCount(3, $tags);
	}

	// ------------------------------------------------------------------
	// PDF
	// ------------------------------------------------------------------

	/** @return array<string, mixed> */
	private static function file(int $id, array $overrides = []): array
	{
		return array_merge([
			'id'            => $id,
			'kind'          => 'original',
			'mime_type'     => 'application/pdf',
			'access'        => 'public',
			'original_name' => 'skripsi.pdf',
		], $overrides);
	}

	/**
	 * @dataProvider providePdfFiles
	 *
	 * @param list<array<string, mixed>> $files
	 */
	public function testPdfFileIsTheOnlyPublicOriginalPdf(array $files, ?int $expected): void
	{
		$this->assertSame($expected, CitationResolver::pdfFile($files)['id'] ?? null);
	}

	/** @return array<string, array{list<array<string, mixed>>, ?int}> */
	public static function providePdfFiles(): array
	{
		return [
			'no files'                 => [[], null],
			'one public original pdf'  => [[self::file(1)], 1],
			'upper case mime'          => [[self::file(1, ['mime_type' => 'Application/PDF'])], 1],
			'several public originals' => [[self::file(1), self::file(2)], null],
			'attachment pdf only'      => [[self::file(1, ['kind' => 'attachment'])], null],
			'original next to an attachment pdf' => [[self::file(1, ['kind' => 'attachment']), self::file(2)], 2],
			'original cover image'     => [[self::file(1, ['mime_type' => 'image/jpeg']), self::file(2)], 2],
			'authenticated'            => [[self::file(1, ['access' => 'authenticated'])], null],
			'private'                  => [[self::file(1, ['access' => 'private'])], null],
			'missing access'           => [[self::file(1, ['access' => null])], null],
			'one public, one private'  => [[self::file(1, ['access' => 'private']), self::file(2)], 2],
		];
	}

	/**
	 * @dataProvider providePdfNames
	 */
	public function testPdfFileNameIsUrlSafe(?string $original, string $expected): void
	{
		$this->assertSame($expected, CitationResolver::pdfFileName(['original_name' => $original]));
	}

	/** @return array<string, array{?string, string}> */
	public static function providePdfNames(): array
	{
		return [
			'plain'        => ['skripsi.pdf', 'skripsi.pdf'],
			'spaces, case' => ['Skripsi Rina Lestari (Final).PDF', 'skripsi-rina-lestari-final.pdf'],
			'no extension' => ['skripsi', 'skripsi.pdf'],
			'only symbols' => ['%%%.pdf', 'file.pdf'],
			'empty'        => ['', 'file.pdf'],
			'missing'      => [null, 'file.pdf'],
		];
	}

	public function testPdfUrlComesLast(): void
	{
		$tags = $this->resolve(
			$this->metadata(['degree_grantor' => 'U', 'lastpage' => '9']),
			null,
			'A Title',
			'https://repo.test/items/a/files/1/a.pdf'
		);

		$this->assertSame(
			['name' => 'citation_pdf_url', 'content' => 'https://repo.test/items/a/files/1/a.pdf'],
			$tags[array_key_last($tags)]
		);
	}

	public function testPdfUrlAloneNeverProducesTags(): void
	{
		$this->assertSame([], $this->resolve(['creators' => []], null, 'A Title', 'https://repo.test/x.pdf'));
		$this->assertArrayNotHasKey('citation_pdf_url', $this->byName($this->resolve($this->metadata(), null, 'A Title', ' ')));
	}

	// ------------------------------------------------------------------
	// Schema warnings
	// ------------------------------------------------------------------

	public function testCompleteThesisSchemaHasNoWarnings(): void
	{
		$this->assertSame([], (new CitationResolver())->schemaWarnings($this->schema(['journal_title'])));
	}

	public function testSchemaWithoutTheMarkerHasNoWarnings(): void
	{
		$this->assertSame([], (new CitationResolver())->schemaWarnings(['label' => 'X', 'fields' => []]));
	}

	public function testWarnsAboutMissingRequiredFields(): void
	{
		$resolver = new CitationResolver();

		$warnings = $resolver->schemaWarnings($this->schema(['creators', 'date_issued', 'journal_title']));

		$this->assertCount(2, $warnings);
		$this->assertStringContainsString('"creators"', $warnings[0]);
		$this->assertStringContainsString('"date_issued"', $warnings[1]);
	}

	public function testWarnsWhenCreatorsHasNoNameSubfieldOrIsNotARepeater(): void
	{
		$resolver = new CitationResolver();

		$schema                        = $this->schema(['journal_title']);
		$schema['fields'][0]['fields'] = [['name' => 'affiliation', 'label' => 'A', 'type' => 'text']];
		$this->assertCount(1, $resolver->schemaWarnings($schema));

		$schema['fields'][0] = ['name' => 'creators', 'label' => 'C', 'type' => 'text'];
		$this->assertCount(1, $resolver->schemaWarnings($schema));
	}

	public function testWarnsWhenDegreeGrantorAndJournalTitleAreBothPresent(): void
	{
		$warnings = (new CitationResolver())->schemaWarnings($this->schema());

		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('conflicting', $warnings[0]);
	}

	public function testShippedThesisSchemaIsACleanCitationSchema(): void
	{
		$schema = json_decode((string) file_get_contents(WRITEPATH . 'schemas/thesis.json'), true);

		$this->assertTrue($schema['citation']);
		$this->assertSame([], (new CitationResolver())->schemaWarnings($schema));
	}
}
