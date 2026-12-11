<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Images;

/** @internal */
final class ImagesConfigTest extends CIUnitTestCase
{
    public function testDefaultImageVariantsAndQualityAreDefined(): void
    {
        $config = new Images();

        $this->assertSame('auto', $config->defaults['engine']);
        $this->assertTrue($config->defaults['fallback']);
        $this->assertSame(85, $config->defaults['quality']['webp']);
        $this->assertSame(85, $config->defaults['quality']['jpeg']);
        $this->assertSame(['small', 'medium', 'large'], array_keys($config->defaults['variants']));
        $this->assertSame(150, $config->defaults['variants']['small']['width']);
        $this->assertSame(150, $config->defaults['variants']['small']['height']);
        $this->assertSame(480, $config->defaults['variants']['medium']['width']);
        $this->assertSame(480, $config->defaults['variants']['medium']['height']);
        $this->assertSame(1024, $config->defaults['variants']['large']['width']);
        $this->assertSame(1024, $config->defaults['variants']['large']['height']);
    }
}
