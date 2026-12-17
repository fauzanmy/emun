<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Items;

use App\Libraries\Items\ItemDraftFromUpload;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Title and item type of a draft created by the batch upload.
 *
 * @internal
 */
final class ItemDraftFromUploadNamingTest extends CIUnitTestCase
{
	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function titles(): iterable
	{
		yield 'extension dropped'       => ['report.pdf', 'report'];
		yield 'underscores and spaces'  => ['annual_report  2025.pdf', 'annual report 2025'];
		yield 'only last extension'     => ['data.backup.csv', 'data.backup'];
		yield 'path removed'            => ['C:\\docs\\my_file.pdf', 'my file'];
		yield 'control characters'      => ["bad\x07name.pdf", 'badname'];
		yield 'unicode kept'            => ['laporan_tahunan_é.pdf', 'laporan tahunan é'];
		yield 'nothing left'            => ['__ _.pdf', 'Untitled Item'];
		// An empty name is sanitized to "file" first.
		yield 'empty'                   => ['', 'file'];
	}

	#[DataProvider('titles')]
	public function testTitleFromFilename(string $filename, string $expected): void
	{
		$this->assertSame($expected, ItemDraftFromUpload::titleFromFilename($filename));
	}

	public function testTitleIsCutAtFiveHundredCharacters(): void
	{
		$title = ItemDraftFromUpload::titleFromFilename(str_repeat('é', 600) . '.pdf');

		$this->assertSame(500, mb_strlen($title));
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function types(): iterable
	{
		yield 'jpeg'        => ['image/jpeg', 'image'];
		yield 'gif'         => ['image/gif', 'image'];
		yield 'mp3'         => ['audio/mpeg', 'audio'];
		yield 'mp4'         => ['video/mp4', 'video'];
		yield 'csv'         => ['text/csv', 'dataset'];
		yield 'xlsx'        => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'dataset'];
		yield 'xls'         => ['application/vnd.ms-excel', 'dataset'];
		yield 'ods'         => ['application/vnd.oasis.opendocument.spreadsheet', 'dataset'];
		yield 'pdf'         => ['application/pdf', 'document'];
		yield 'plain text'  => ['text/plain', 'document'];
		yield 'zip'         => ['application/zip', 'document'];
		yield 'docx'        => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'document'];
		yield 'unknown'     => ['font/woff2', 'document'];
	}

	#[DataProvider('types')]
	public function testItemTypeFor(string $mimeType, string $expected): void
	{
		$this->assertSame($expected, ItemDraftFromUpload::itemTypeFor($mimeType));
	}
}
