<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Themes;

use App\Libraries\Themes\ThemeManager;
use CodeIgniter\Test\CIUnitTestCase;

final class TestableThemeManager extends ThemeManager
{
    public function __construct(string $themePath)
    {
        $this->themePath = rtrim($themePath, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR;
    }
}

/**
 * @internal
 */
final class ThemeManagerTest extends CIUnitTestCase
{
    private string $themePath;

    private TestableThemeManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->themePath = sys_get_temp_dir()
            . '/emun-themes-'
            . bin2hex(random_bytes(4));

        mkdir($this->themePath, 0775, true);

        $this->manager = new TestableThemeManager($this->themePath);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->themePath);

        parent::tearDown();
    }

    public function testReadsRequiredAndOptionalThemeMetadata(): void
    {
        $this->createTheme('campus', [
            'name' => 'Campus',
            'version' => '1.2.0',
            'author' => 'Emun Team',
        ]);

        $theme = $this->manager->getTheme('campus');

        $this->assertIsArray($theme);
        $this->assertSame('campus', $theme['slug']);
        $this->assertSame('Campus', $theme['name']);
        $this->assertSame('1.2.0', $theme['version']);
        $this->assertSame('Emun Team', $theme['author']);
        $this->assertNull($theme['description']);
        $this->assertNull($theme['homepage']);
        $this->assertNull($theme['license']);
        $this->assertNull($theme['screenshot']);
    }

    public function testDiscoversSupportedThemeScreenshot(): void
    {
        $this->createTheme('campus', [
            'name' => 'Campus',
            'version' => '1.0.0',
        ]);

        file_put_contents($this->themePath . '/campus/screenshot.webp', 'image');

        $theme = $this->manager->getTheme('campus');

        $this->assertIsArray($theme);
        $this->assertSame('screenshot.webp', $theme['screenshot']);
    }

    public function testRejectsMalformedOrIncompleteThemeMetadata(): void
    {
        mkdir($this->themePath . '/malformed');
        file_put_contents($this->themePath . '/malformed/theme.json', '{invalid');

        $this->createTheme('missing-version', [
            'name' => 'Missing Version',
        ]);

        $this->assertNull($this->manager->getTheme('malformed'));
        $this->assertNull($this->manager->getTheme('missing-version'));
    }

    public function testRejectsInvalidThemeSlug(): void
    {
        $this->assertNull($this->manager->getTheme('../outside'));
        $this->assertFalse($this->manager->themeExists('../outside'));
    }

    public function testListsOnlyThemesWithValidMetadata(): void
    {
        $this->createTheme('valid-theme', [
            'name' => 'Valid',
            'version' => '1.0.0',
        ]);

        mkdir($this->themePath . '/invalid-theme');

        $themes = $this->manager->getThemes();

        $this->assertCount(1, $themes);
        $this->assertSame('valid-theme', $themes[0]['slug']);
    }

    /**
     * @param array<string, string> $metadata
     */
    private function createTheme(string $slug, array $metadata): void
    {
        $directory = $this->themePath . '/' . $slug;

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents(
            $directory . '/theme.json',
            json_encode($metadata, JSON_THROW_ON_ERROR)
        );
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;

            if (is_dir($path) && ! is_link($path)) {
                $this->removeDirectory($path);
                continue;
            }

            @unlink($path);
        }

        @rmdir($directory);
    }
}
