<?php

declare(strict_types=1);

namespace App\Libraries\Tags;

use App\Models\ItemTagModel;
use App\Models\TagModel;
use InvalidArgumentException;
use RuntimeException;

class TagService
{
    private const MAX_TAGS_PER_ITEM = 50;

    public function __construct(
        private readonly TagModel $tagModel,
        private readonly ItemTagModel $itemTagModel
    ) {
    }

    /**
     * Get all tags, optionally filtered by name.
     *
     * @return list<array<string, mixed>>
     */
    public function getAllTags(?string $search = null): array
    {
        $builder = $this->tagModel
            ->builder()
            ->orderBy('name', 'ASC');

        if ($search !== null && trim($search) !== '') {
            $builder->like('name', trim($search), 'both', null, true);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * Find a tag by ID.
     *
     * @return array<string, mixed>|null
     */
    public function getTagById(int $id): ?array
    {
        return $this->tagModel->find($id);
    }

    /**
     * Find a tag by slug.
     *
     * @return array<string, mixed>|null
     */
    public function getTagBySlug(string $slug): ?array
    {
        return $this->tagModel
            ->where('slug', trim($slug))
            ->first();
    }

    /**
     * Create a new tag and generate its slug automatically.
     */
    public function createTag(string $name): int
    {
        $name = $this->normalizeName($name);

        if ($this->nameExists($name)) {
            throw new InvalidArgumentException(
                "Tag '{$name}' already exists."
            );
        }

        $slug = $this->tagModel->generateUniqueSlug($name);

        $id = $this->tagModel->insert([
            'name' => $name,
            'slug' => $slug,
        ]);

        if ($id === false) {
            throw new RuntimeException(
                'Failed to create tag: '
                . implode(', ', $this->tagModel->errors())
            );
        }

        return (int) $id;
    }

    /**
     * Update an existing tag.
     */
    public function updateTag(int $id, string $name): bool
    {
        $tag = $this->tagModel->find($id);

        if ($tag === null) {
            return false;
        }

        $name = $this->normalizeName($name);

        if ($this->nameExists($name, $id)) {
            throw new InvalidArgumentException(
                "Tag '{$name}' already exists."
            );
        }

        $slug = $this->tagModel->generateUniqueSlug($name, $id);

        $updated = $this->tagModel->update($id, [
            'name' => $name,
            'slug' => $slug,
        ]);

        if ($updated === false) {
            throw new RuntimeException(
                'Failed to update tag: '
                . implode(', ', $this->tagModel->errors())
            );
        }

        return true;
    }

    /**
     * Delete a tag.
     *
     * Related item_tags records are removed by the database
     * foreign key ON DELETE CASCADE constraint.
     */
    public function deleteTag(int $id): bool
    {
        if ($this->tagModel->find($id) === null) {
            return false;
        }

        if ($this->tagModel->delete($id) === false) {
            throw new RuntimeException('Failed to delete tag.');
        }

        return true;
    }

    /**
     * Get all tags assigned to an item.
     *
     * @return list<array<string, mixed>>
     */
    public function getItemTags(int $itemId): array
    {
        return $this->itemTagModel->getTagsForItem($itemId);
    }

    /**
     * Get tag IDs assigned to an item.
     *
     * @return list<int>
     */
    public function getItemTagIds(int $itemId): array
    {
        return $this->itemTagModel->getTagIdsForItem($itemId);
    }

    /**
     * Replace all tags assigned to an item.
     *
     * Every submitted tag ID must exist.
     *
     * @param array<int, mixed> $tagIds
     */
    public function syncItemTags(int $itemId, array $tagIds): bool
    {
        if ($itemId < 1) {
            throw new InvalidArgumentException('Invalid item ID.');
        }

        $tagIds = $this->normalizeTagIds($tagIds);

        if ($tagIds !== []) {
            $existing = $this->tagModel
                ->builder()
                ->select('id')
                ->whereIn('id', $tagIds)
                ->countAllResults();

            if ($existing !== count($tagIds)) {
                throw new InvalidArgumentException(
                    'One or more selected tags do not exist.'
                );
            }
        }

        return $this->itemTagModel->syncForItem($itemId, $tagIds);
    }

    /**
     * Tags whose name contains $query, names starting with it first,
     * for the item form's tag suggestions.
     *
     * @return list<string>
     */
    public function suggestTagNames(string $query, int $limit = 10): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $names = array_column(
            $this->tagModel
                ->builder()
                ->select('name')
                ->like('name', $query, 'both', null, true)
                ->orderBy('name', 'ASC')
                ->limit(50)
                ->get()
                ->getResultArray(),
            'name'
        );

        $lowerQuery = mb_strtolower($query);

        // Stable sort: prefix matches first, alphabetical within each group.
        usort(
            $names,
            static fn (string $a, string $b): int =>
                (int) ! str_starts_with(mb_strtolower($a), $lowerQuery)
                <=> (int) ! str_starts_with(mb_strtolower($b), $lowerQuery)
        );

        return array_slice($names, 0, $limit);
    }

    /**
     * Split a comma-separated tag string into clean, unique names.
     *
     * Whitespace is collapsed and names that differ only in letter case
     * count as one (the first spelling wins).
     *
     * @return list<string>
     */
    public static function parseTagNames(string $input): array
    {
        $names = [];

        foreach (explode(',', $input) as $part) {
            $name = trim((string) preg_replace('/\s+/u', ' ', $part));

            if ($name === '') {
                continue;
            }

            $names[mb_strtolower($name)] ??= $name;
        }

        return array_values($names);
    }

    /**
     * Replace an item's tags using tag names.
     *
     * Names match existing tags without regard to letter case. A name with
     * no tag is created when $allowCreate is true and rejected otherwise.
     * Call this inside the item's transaction so new tags roll back too.
     *
     * @param list<string> $names Names from parseTagNames().
     */
    public function syncItemTagNames(
        int $itemId,
        array $names,
        bool $allowCreate
    ): bool {
        return $this->syncItemTags(
            $itemId,
            $this->resolveTagIds($names, $allowCreate)
        );
    }

    /**
     * Tag IDs for the given names, creating missing tags when allowed.
     *
     * @param list<string> $names
     * @return list<int>
     */
    private function resolveTagIds(array $names, bool $allowCreate): array
    {
        if ($names === []) {
            return [];
        }

        if (count($names) > self::MAX_TAGS_PER_ITEM) {
            throw new InvalidArgumentException(
                'An item cannot have more than '
                . self::MAX_TAGS_PER_ITEM . ' tags.'
            );
        }

        $names = array_map($this->normalizeName(...), $names);

        $existing = [];

        $rows = $this->tagModel
            ->builder()
            ->select('id, name')
            ->whereIn('LOWER(name)', array_map('mb_strtolower', $names))
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $existing[mb_strtolower((string) $row['name'])] = (int) $row['id'];
        }

        $missing = array_values(array_filter(
            $names,
            static fn (string $name): bool =>
                ! isset($existing[mb_strtolower($name)])
        ));

        if ($missing !== [] && ! $allowCreate) {
            throw new InvalidArgumentException(
                'These tags do not exist yet: ' . implode(', ', $missing)
                . '. Ask an editor to create them, or remove them.'
            );
        }

        $ids = [];

        foreach ($names as $name) {
            $ids[] = $existing[mb_strtolower($name)]
                ?? $this->createTag($name);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Normalize and validate a tag name.
     */
    private function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new InvalidArgumentException(
                'Tag name cannot be empty.'
            );
        }

        if (mb_strlen($name) > 100) {
            throw new InvalidArgumentException(
                'Tag name cannot exceed 100 characters.'
            );
        }

        return $name;
    }

    /**
     * Check whether a tag name already exists.
     */
    private function nameExists(
        string $name,
        ?int $ignoreId = null
    ): bool {
        $builder = $this->tagModel
            ->builder()
            ->where('LOWER(name) =', mb_strtolower($name));

        if ($ignoreId !== null) {
            $builder->where('id !=', $ignoreId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * Normalize tag IDs and reject invalid values.
     *
     * @param array<int, mixed> $tagIds
     * @return list<int>
     */
    private function normalizeTagIds(array $tagIds): array
    {
        $normalized = [];

        foreach ($tagIds as $tagId) {
            if (
                ! is_int($tagId)
                && ! (is_string($tagId) && ctype_digit($tagId))
            ) {
                throw new InvalidArgumentException(
                    'Tag IDs must be positive integers.'
                );
            }

            $id = (int) $tagId;

            if ($id < 1) {
                throw new InvalidArgumentException(
                    'Tag IDs must be positive integers.'
                );
            }

            $normalized[] = $id;
        }

        $normalized = array_values(array_unique($normalized));

        if (count($normalized) > self::MAX_TAGS_PER_ITEM) {
            throw new InvalidArgumentException(
                'An item cannot have more than '
                . self::MAX_TAGS_PER_ITEM . ' tags.'
            );
        }

        return $normalized;
    }
}
