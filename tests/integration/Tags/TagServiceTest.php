<?php

declare(strict_types=1);

namespace Tests\Integration\Tags;

use App\Libraries\Tags\TagService;
use App\Models\ItemTagModel;
use App\Models\TagModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use InvalidArgumentException;

/**
 * @internal
 */
final class TagServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $DBGroup     = 'tests';
    protected $namespace   = null;
    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = true;

    private TagService $service;

    private int $userId;
    private int $itemA;
    private int $itemB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['item_tags', 'tags', 'items', 'collections', 'users'] as $table) {
            $this->db->table($table)->emptyTable();
        }

        $this->service = new TagService(
            new TagModel(),
            new ItemTagModel()
        );

        $this->db->table('users')->insert([
            'username' => 'tag-service-' . bin2hex(random_bytes(4)),
            'active'   => 1,
        ]);

        $this->userId = (int) $this->db->insertID();

        $this->itemA = $this->createItem();
        $this->itemB = $this->createItem();
    }

    /*
    |--------------------------------------------------------------------------
    | Tag CRUD
    |--------------------------------------------------------------------------
    */

    public function testCreatesTagWithAutomaticSlug(): void
    {
        $id = $this->service->createTag('Sejarah Indonesia');

        $this->seeInDatabase('tags', [
            'id'   => $id,
            'name' => 'Sejarah Indonesia',
            'slug' => 'sejarah-indonesia',
        ]);
    }

    public function testRejectsDuplicateTagName(): void
    {
        $this->service->createTag('Sejarah');

        $this->expectException(InvalidArgumentException::class);

        $this->service->createTag('Sejarah');
    }

    public function testRejectsEmptyTagName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->createTag('   ');
    }

    public function testRejectsTagNameExceedingLimit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->createTag(str_repeat('a', 101));
    }

    public function testUpdatesTagNameAndSlug(): void
    {
        $id = $this->service->createTag('Sejarah');

        $this->assertTrue(
            $this->service->updateTag($id, 'Sejarah Dunia')
        );

        $this->seeInDatabase('tags', [
            'id'   => $id,
            'name' => 'Sejarah Dunia',
            'slug' => 'sejarah-dunia',
        ]);
    }

    public function testReturnsFalseWhenUpdatingMissingTag(): void
    {
        $this->assertFalse(
            $this->service->updateTag(999999, 'Sejarah')
        );
    }

    public function testRejectsDuplicateNameWhenUpdatingTag(): void
    {
        $this->service->createTag('Sejarah');
        $second = $this->service->createTag('Budaya');

        $this->expectException(InvalidArgumentException::class);

        $this->service->updateTag($second, 'Sejarah');
    }

    public function testDeletesTagAndItsPivotRelations(): void
    {
        $tagId = $this->service->createTag('Sejarah');

        $this->service->syncItemTags($this->itemA, [$tagId]);

        $this->assertTrue(
            $this->service->deleteTag($tagId)
        );

        $this->dontSeeInDatabase('tags', ['id' => $tagId]);
        $this->dontSeeInDatabase('item_tags', ['tag_id' => $tagId]);

        // Deleting a tag must never delete its item.
        $this->seeInDatabase('items', ['id' => $this->itemA]);
    }

    public function testReturnsFalseWhenDeletingMissingTag(): void
    {
        $this->assertFalse(
            $this->service->deleteTag(999999)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Tag Lookup
    |--------------------------------------------------------------------------
    */

    public function testGetsTagByIdAndSlug(): void
    {
        $id = $this->service->createTag('Sejarah');

        $byId   = $this->service->getTagById($id);
        $bySlug = $this->service->getTagBySlug('sejarah');

        $this->assertSame($id, (int) $byId['id']);
        $this->assertSame($id, (int) $bySlug['id']);
    }

    public function testGetsAllTagsInAlphabeticalOrder(): void
    {
        $this->service->createTag('Sejarah');
        $this->service->createTag('Budaya');
        $this->service->createTag('Arsip');

        $tags = $this->service->getAllTags();

        $this->assertSame(
            ['Arsip', 'Budaya', 'Sejarah'],
            array_column($tags, 'name')
        );
    }

    public function testFiltersTagsByName(): void
    {
        $this->service->createTag('Sejarah Indonesia');
        $this->service->createTag('Sejarah Dunia');
        $this->service->createTag('Budaya');

        $tags = $this->service->getAllTags('Sejarah');

        $this->assertCount(2, $tags);
    }

    /*
    |--------------------------------------------------------------------------
    | Item Tag Synchronization
    |--------------------------------------------------------------------------
    */

    public function testSyncsTagsWithItem(): void
    {
        $tagA = $this->service->createTag('Sejarah');
        $tagB = $this->service->createTag('Budaya');

        $this->assertTrue(
            $this->service->syncItemTags(
                $this->itemA,
                [$tagA, $tagB]
            )
        );

        $this->assertCount(
            2,
            $this->service->getItemTags($this->itemA)
        );

        $this->assertCount(
            2,
            $this->service->getItemTagIds($this->itemA)
        );
    }

    public function testRejectsInvalidTagIds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->syncItemTags($this->itemA, [0]);
    }

    public function testRejectsNonIntegerTagIds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->syncItemTags($this->itemA, ['invalid']);
    }

    public function testRejectsNonExistingTagIds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->syncItemTags($this->itemA, [999999]);
    }

    public function testInvalidTagDoesNotReplaceExistingRelations(): void
    {
        $tagId = $this->service->createTag('Sejarah');

        $this->service->syncItemTags($this->itemA, [$tagId]);

        try {
            $this->service->syncItemTags(
                $this->itemA,
                [999999]
            );

            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            // Expected.
        }

        $this->assertSame(
            [$tagId],
            $this->service->getItemTagIds($this->itemA)
        );
    }

    public function testRejectsInvalidItemId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->syncItemTags(0, []);
    }

    public function testEmptyTagListRemovesAllItemTags(): void
    {
        $tagId = $this->service->createTag('Sejarah');

        $this->service->syncItemTags($this->itemA, [$tagId]);

        $this->assertTrue(
            $this->service->syncItemTags($this->itemA, [])
        );

        $this->assertSame(
            [],
            $this->service->getItemTagIds($this->itemA)
        );
    }

    public function testSyncDoesNotAffectOtherItems(): void
    {
        $tagA = $this->service->createTag('Sejarah');
        $tagB = $this->service->createTag('Budaya');

        $this->service->syncItemTags($this->itemA, [$tagA]);
        $this->service->syncItemTags($this->itemB, [$tagB]);

        $this->service->syncItemTags($this->itemA, []);

        $this->assertSame(
            [$tagB],
            $this->service->getItemTagIds($this->itemB)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Tag names (item form)
    |--------------------------------------------------------------------------
    */

    public function testParseTagNamesTrimsCollapsesAndDedupes(): void
    {
        $this->assertSame(
            ['Sejarah Indonesia', 'batik'],
            TagService::parseTagNames(" Sejarah \t Indonesia ,, batik ,sejarah indonesia, Batik,")
        );
        $this->assertSame([], TagService::parseTagNames(' , '));
    }

    public function testSyncItemTagNamesMatchesExistingTagsIgnoringCase(): void
    {
        $tagId = $this->service->createTag('Sejarah');

        $this->service->syncItemTagNames($this->itemA, ['SEJARAH'], false);

        $this->assertSame([$tagId], $this->service->getItemTagIds($this->itemA));
        $this->assertSame(1, $this->db->table('tags')->countAllResults());
    }

    public function testSyncItemTagNamesCreatesMissingTagsWhenAllowed(): void
    {
        $existing = $this->service->createTag('Sejarah');

        $this->service->syncItemTagNames($this->itemA, ['Sejarah', 'Budaya Jawa'], true);

        $created = $this->service->getTagBySlug('budaya-jawa');

        $this->assertNotNull($created);
        $this->assertSame('Budaya Jawa', $created['name']);
        $this->assertSame(
            [$existing, (int) $created['id']],
            $this->service->getItemTagIds($this->itemA)
        );
    }

    public function testSyncItemTagNamesRejectsMissingTagsWhenNotAllowed(): void
    {
        $this->service->createTag('Sejarah');

        try {
            $this->service->syncItemTagNames($this->itemA, ['Sejarah', 'Baru', 'Lain'], false);
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(
                'These tags do not exist yet: Baru, Lain. Ask an editor to create them, or remove them.',
                $e->getMessage()
            );
        }

        $this->assertSame(1, $this->db->table('tags')->countAllResults());
        $this->assertSame([], $this->service->getItemTagIds($this->itemA));
    }

    public function testSyncItemTagNamesRejectsTooLongName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Tag name cannot exceed 100 characters.');

        $this->service->syncItemTagNames($this->itemA, [str_repeat('a', 101)], true);
    }

    public function testSyncItemTagNamesWithEmptyListClearsTags(): void
    {
        $tagId = $this->service->createTag('Sejarah');
        $this->service->syncItemTags($this->itemA, [$tagId]);

        $this->service->syncItemTagNames($this->itemA, [], false);

        $this->assertSame([], $this->service->getItemTagIds($this->itemA));
    }

    public function testSuggestTagNamesPutsPrefixMatchesFirst(): void
    {
        foreach (['Arsip Kota', 'Kota Lama', 'Kota Tua', 'Desa'] as $name) {
            $this->service->createTag($name);
        }

        $this->assertSame(
            ['Kota Lama', 'Kota Tua', 'Arsip Kota'],
            $this->service->suggestTagNames('kota')
        );
        $this->assertSame(['Kota Lama'], $this->service->suggestTagNames('kota', 1));
        $this->assertSame([], $this->service->suggestTagNames('  '));
    }

    /*
    |--------------------------------------------------------------------------
    | Fixtures
    |--------------------------------------------------------------------------
    */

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
