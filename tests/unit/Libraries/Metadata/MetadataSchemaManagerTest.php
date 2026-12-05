<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Metadata;

use App\Libraries\Metadata\MetadataSchemaManager;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class MetadataSchemaManagerTest extends CIUnitTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir() . '/emun_mgr_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/builtin', 0777, true);
        mkdir($this->dir . '/custom', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->dir . '/builtin');
        rmdir($this->dir . '/custom');
        rmdir($this->dir);

        parent::tearDown();
    }

    private function write(string $where, string $name, mixed $content): void
    {
        file_put_contents(
            "{$this->dir}/{$where}/{$name}.json",
            is_string($content) ? $content : json_encode($content)
        );
    }

    private function schema(string $label = 'X', array $extra = []): array
    {
        return $extra + [
            'label'  => $label,
            'fields' => [['name' => 'a', 'label' => 'A', 'type' => 'text']],
        ];
    }

    private function manager(): MetadataSchemaManager
    {
        return new MetadataSchemaManager(
            $this->dir . '/builtin',
            $this->dir . '/custom'
        );
    }

    public function testLoadsBuiltInAndCustomSchemasWithDefaults(): void
    {
        $this->write('builtin', 'general', $this->schema('General'));
        $this->write('custom', 'thesis', $this->schema('Thesis'));

        $manager = $this->manager();

        $this->assertSame(['general', 'thesis'], array_keys($manager->all()));
        $this->assertSame(1, $manager->get('thesis')['version']);
        $this->assertTrue($manager->get('thesis')['active']);
        $this->assertSame('custom', $manager->get('thesis')['source']);
    }

    public function testBuiltInWinsOnKeyConflict(): void
    {
        $this->write('builtin', 'general', $this->schema('Built-in'));
        $this->write('custom', 'general', $this->schema('Custom'));

        $manager = $this->manager();

        $this->assertSame('Built-in', $manager->get('general')['label']);
        $this->assertCount(1, $manager->warnings());
    }

    public function testInactiveSchemaIsHiddenFromActiveOnly(): void
    {
        $this->write('custom', 'old', $this->schema('Old', ['active' => false]));

        $manager = $this->manager();

        $this->assertNotNull($manager->get('old'));
        $this->assertNull($manager->getActive('old'));
        $this->assertSame([], $manager->all(true));
    }

    public function testInvalidFilesBecomeWarningsAndAreSkipped(): void
    {
        $this->write('custom', 'broken', '{ not json');
        $this->write('custom', 'Bad-Name', $this->schema());
        $this->write('custom', 'nolabel', ['fields' => []]);
        $this->write('custom', 'unknownprop', $this->schema('U', ['default_item_type' => 'x']));
        $this->write('custom', 'good', $this->schema('Good'));

        $manager = $this->manager();

        $this->assertSame(['good'], array_keys($manager->all()));
        $this->assertCount(4, $manager->warnings());
    }
}
