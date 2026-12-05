<?php

declare(strict_types=1);

namespace Tests\Integration\Tags;

use App\Models\ItemTagModel;
use App\Models\TagModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class TagModelsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $DBGroup     = 'tests';
    protected $namespace   = null;
    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;

    private TagModel $tags;
    private ItemTagModel $itemTags;

    private int $userId;
    private int $itemA;
    private int $itemB;

    protected function setUp(): void
    {
        parent::setUp();

        // Empty pivot tables before their referenced tables.
        foreach (['item_tags', 'tags', 'items', 'collections', 'users'] as $table) {
            $this->db->table($table)->emptyTable();
        }

        $this->tags     = new TagModel();
        $this->itemTags = new ItemTagModel();

        $this->db->table('users')->insert([
            'username' => 'tag-tester-' . bin2hex(random_bytes(4)),
            'active'   => 1,
        ]);

        $this->userId = (int) $this->db->insertID();

        $this->itemA = $this->createItem();
        $this->itemB = $this->createItem();
    }

    /*
    |--------------------------------------------------------------------------
    | TagModel
    |--------------------------------------------------------------------------
    */

    public function testCreatesTag(): void
    {
        $id = $this->tags->insert([
            'name' => 'Sejarah',
            'slug' => 'sejarah',
        ]);

        $this->assertNotFalse($id);

        $this->seeInDatabase('tags', [
            'id'   => $id,
            'name' => 'Sejarah',
            'slug' => 'sejarah',
        ]);
    }

    public function testGeneratesUniqueSlug(): void
    {
        $first = $this->tags->generateUniqueSlug('Sejarah');

        $this->assertSame('sejarah', $first);

        $this->tags->insert([
            'name' => 'Sejarah',
            'slug' => $first,
        ]);

        $second = $this->tags->generateUniqueSlug('Sejarah');

        $this->assertSame('sejarah-1', $second);
    }

    public function testGeneratesSlugForEmptyNormalizedName(): void
    {
        $slug = $this->tags->generateUniqueSlug('!!!');

        $this->assertSame('tag', $slug);
    }

    public function testGeneratesSlugWithinDatabaseLimit(): void
    {
        $name = str_repeat('a', 150);

        $slug = $this->tags->generateUniqueSlug($name);

        $this->assertLessThanOrEqual(120, strlen($slug));
    }

    /*
    |--------------------------------------------------------------------------
    | ItemTagModel
    |--------------------------------------------------------------------------
    */

    public function testSyncsTagsForItem(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');
        $tagB = $this->createTag('Budaya', 'budaya');

        $result = $this->itemTags->syncForItem(
            $this->itemA,
            [$tagA, $tagB]
        );

        $this->assertTrue($result);

        $ids = $this->itemTags->getTagIdsForItem($this->itemA);

        sort($ids);

        $expected = [$tagA, $tagB];
        sort($expected);

        $this->assertSame($expected, $ids);
    }

    public function testSyncReplacesExistingTags(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');
        $tagB = $this->createTag('Budaya', 'budaya');
        $tagC = $this->createTag('Sains', 'sains');

        $this->itemTags->syncForItem(
            $this->itemA,
            [$tagA, $tagB]
        );

        $this->itemTags->syncForItem(
            $this->itemA,
            [$tagC]
        );

        $this->assertSame(
            [$tagC],
            $this->itemTags->getTagIdsForItem($this->itemA)
        );
    }

    public function testSyncWithEmptyArrayRemovesAllTags(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');

        $this->itemTags->syncForItem($this->itemA, [$tagA]);

        $this->assertTrue(
            $this->itemTags->syncForItem($this->itemA, [])
        );

        $this->assertSame(
            [],
            $this->itemTags->getTagIdsForItem($this->itemA)
        );
    }

    public function testSyncRemovesDuplicateTagIds(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');

        $this->itemTags->syncForItem(
            $this->itemA,
            [$tagA, $tagA, $tagA]
        );

        $this->assertSame(
            [$tagA],
            $this->itemTags->getTagIdsForItem($this->itemA)
        );
    }

    public function testSyncDoesNotAffectOtherItems(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');
        $tagB = $this->createTag('Budaya', 'budaya');

        $this->itemTags->syncForItem($this->itemA, [$tagA]);
        $this->itemTags->syncForItem($this->itemB, [$tagB]);

        $this->itemTags->syncForItem($this->itemA, []);

        $this->assertSame(
            [],
            $this->itemTags->getTagIdsForItem($this->itemA)
        );

        $this->assertSame(
            [$tagB],
            $this->itemTags->getTagIdsForItem($this->itemB)
        );
    }

    public function testGetsTagsForItem(): void
    {
        $tagA = $this->createTag('Sejarah', 'sejarah');
        $tagB = $this->createTag('Budaya', 'budaya');

        $this->itemTags->syncForItem(
            $this->itemA,
            [$tagA, $tagB]
        );

        $result = $this->itemTags->getTagsForItem($this->itemA);

        $this->assertCount(2, $result);
        $this->assertSame('Budaya', $result[0]['name']);
        $this->assertSame('Sejarah', $result[1]['name']);
    }

    /*
    |--------------------------------------------------------------------------
    | Fixtures
    |--------------------------------------------------------------------------
    */

    private function createTag(string $name, string $slug): int
    {
        $id = $this->tags->insert([
            'name' => $name,
            'slug' => $slug,
        ]);

        $this->assertNotFalse($id);

        return (int) $id;
    }

    private function createItem(): int
    {
        $unique = bin2hex(random_bytes(5));

        $this->db->table('items')->insert([
            'ulid'       => strtoupper(bin2hex(random_bytes(13))),
            'created_by' => $this->userId,
            'owner_id'   => $this->userId,
            'title'      => 'Test item ' . $unique,
            'slug'       => 'test-item-' . $unique,
            'item_type'  => 'document',
            'status'     => 'draft',
        ]);

        return (int) $this->db->insertID();
    }
}
