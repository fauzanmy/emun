<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Images;

use App\Libraries\Images\ImageProcessingSettings;
use CodeIgniter\Test\CIUnitTestCase;

/** @internal */
final class ImageProcessingSettingsTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        foreach (['Images.quality', 'Images.variants', 'Images.sharpen'] as $key) {
            setting()->forget($key);
        }

        // Reset the request-level settings cache to application defaults.
        (new ImageProcessingSettings())->all(true);

        parent::tearDown();
    }

    public function testDimensionsCanBeOverriddenWhileVariantNamesRemainFixed(): void
    {
        setting()->set('Images.variants', [
            'small' => [
                'enabled' => true,
                'width'   => 320,
                'height'  => 240,
            ],
            'medium' => [
                'enabled' => true,
                'width'   => 720,
                'height'  => 540,
            ],
            'large' => [
                'enabled' => false,
                'width'   => 1920,
                'height'  => 1080,
            ],
            // Unknown/obsolete keys must not become extra variants.
            'thumbnail' => ['enabled' => true, 'width' => 999, 'height' => 999],
        ]);

        $settings = (new ImageProcessingSettings())->all(true);

        $this->assertSame(['small', 'medium', 'large'], array_keys($settings['variants']));
        $this->assertSame(320, $settings['variants']['small']['width']);
        $this->assertSame(240, $settings['variants']['small']['height']);
        $this->assertSame(720, $settings['variants']['medium']['width']);
        $this->assertSame(540, $settings['variants']['medium']['height']);
        $this->assertFalse($settings['variants']['large']['enabled']);
        $this->assertSame(1920, $settings['variants']['large']['width']);
    }

    public function testDimensionsAreClampedToSafeRangeWhenSettingsAreRead(): void
    {
        setting()->set('Images.variants', [
            'small' => ['width' => 0, 'height' => 5000],
        ]);

        $settings = (new ImageProcessingSettings())->all(true);

        $this->assertSame(1, $settings['variants']['small']['width']);
        $this->assertSame(4096, $settings['variants']['small']['height']);
    }
}
