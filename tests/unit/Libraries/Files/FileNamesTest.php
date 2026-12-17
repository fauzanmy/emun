<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Files;

use App\Libraries\Files\FileNames;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class FileNamesTest extends CIUnitTestCase
{
	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function names(): iterable
	{
		yield 'plain name'          => ['report.pdf', 'report.pdf'];
		yield 'unix path'           => ['/var/tmp/report.pdf', 'report.pdf'];
		yield 'windows path'        => ['C:\\Users\\me\\report.pdf', 'report.pdf'];
		yield 'traversal'           => ['../../etc/passwd', 'passwd'];
		yield 'control characters'  => ["re\x00po\x1Frt\x7F.pdf", 'report.pdf'];
		yield 'surrounding spaces'  => ['  report.pdf  ', 'report.pdf'];
		yield 'inner spaces kept'   => ['annual report.pdf', 'annual report.pdf'];
		yield 'unicode kept'        => ['laporan tahunan é.pdf', 'laporan tahunan é.pdf'];
		yield 'empty'               => ['', 'file'];
		yield 'only separators'     => ['///', 'file'];
		yield 'only control chars'  => ["\x01\x02", 'file'];
	}

	#[DataProvider('names')]
	public function testSanitize(string $input, string $expected): void
	{
		$this->assertSame($expected, FileNames::sanitize($input));
	}

	public function testFallbackCanBeChosen(): void
	{
		$this->assertSame('download', FileNames::sanitize('', 'download'));
		$this->assertSame('a.pdf', FileNames::sanitize('a.pdf', 'download'));
	}
}
