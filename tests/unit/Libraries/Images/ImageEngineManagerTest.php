<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Images;

use App\Libraries\Images\ImageEngineManager;
use App\Libraries\Images\Engines\ImageEngineInterface;
use CodeIgniter\Test\CIUnitTestCase;
use RuntimeException;

/** @internal */
final class ImageEngineManagerTest extends CIUnitTestCase
{
    public function testAutoPrefersImagickWhenAvailable(): void
    {
        $gd = $this->fakeEngine('gd');
        $imagick = $this->fakeEngine('imagick');
        $manager = new ImageEngineManager($gd, $imagick);

        $result = $manager->generate('/tmp/source.jpg', '/tmp/output', [
            'engine' => 'auto', 'fallback' => true, 'variants' => [],
        ]);

        $this->assertSame('imagick', $result['engine']);
    }

    public function testAutoUsesGdWhenImagickIsUnavailable(): void
    {
        $gd = $this->fakeEngine('gd');
        $imagick = $this->fakeEngine('imagick', false);
        $manager = new ImageEngineManager($gd, $imagick);

        $result = $manager->generate('/tmp/source.jpg', '/tmp/output', [
            'engine' => 'auto', 'fallback' => true, 'variants' => [],
        ]);

        $this->assertSame('gd', $result['engine']);
    }

    public function testForcedImagickFallsBackWhenImagickIsUnavailable(): void
    {
        $gd = $this->fakeEngine('gd');
        $imagick = $this->fakeEngine('imagick', false);
        $manager = new ImageEngineManager($gd, $imagick);

        $result = $manager->generate('/tmp/source.jpg', '/tmp/output', [
            'engine' => 'imagick', 'fallback' => true, 'variants' => [],
        ]);

        $this->assertSame('gd', $result['engine']);
    }

    public function testFallsBackToGdWhenImagickThrows(): void
    {
        $gd = $this->fakeEngine('gd');
        $imagick = $this->fakeEngine('imagick', true, true);
        $manager = new ImageEngineManager($gd, $imagick);

        $result = $manager->generate('/tmp/source.jpg', '/tmp/output', [
            'engine' => 'auto', 'fallback' => true, 'variants' => [],
        ]);

        $this->assertSame('gd', $result['engine']);
    }

    private function fakeEngine(string $name, bool $available = true, bool $throws = false): ImageEngineInterface
    {
        return new class($name, $available, $throws) implements ImageEngineInterface {
            public function __construct(
                private string $engineName,
                private bool $available,
                private bool $throws
            ) {}

            public function name(): string { return $this->engineName; }
            public function isAvailable(): bool { return $this->available; }

            public function generateVariants(string $sourcePath, string $destinationDirectory, array $settings): array
            {
                if ($this->throws) throw new RuntimeException('Simulated engine failure.');
                return ['engine' => $this->engineName];
            }
        };
    }
}
