<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ItemTagModel extends Model
{
    protected $table         = 'item_tags';
    protected $primaryKey    = 'item_id';
    protected $useTimestamps = false;
    protected $returnType    = 'array';

    protected $allowedFields = [
        'item_id',
        'tag_id',
    ];

    /**
     * Get tag IDs assigned to an item.
     *
     * @return int[]
     */
    public function getTagIdsForItem(int $itemId): array
    {
        $rows = $this->db->table($this->table)
            ->select('tag_id')
            ->where('item_id', $itemId)
            ->get()
            ->getResultArray();

        return array_map(
            static fn (array $row): int => (int) $row['tag_id'],
            $rows
        );
    }

    /**
     * Get tags assigned to an item.
     */
    public function getTagsForItem(int $itemId): array
    {
        return $this->db->table('tags')
            ->select('tags.*')
            ->join(
                'item_tags',
                'item_tags.tag_id = tags.id'
            )
            ->where('item_tags.item_id', $itemId)
            ->orderBy('tags.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Replace all tag relations for an item.
     *
     * @param int[] $tagIds
     */
    public function syncForItem(int $itemId, array $tagIds): bool
    {
        $tagIds = array_values(array_unique(array_filter(
            array_map('intval', $tagIds),
            static fn (int $id): bool => $id > 0
        )));

        $this->db->transBegin();

        try {
            $this->db->table($this->table)
                ->where('item_id', $itemId)
                ->delete();

            if ($tagIds !== []) {
                $rows = [];

                foreach ($tagIds as $tagId) {
                    $rows[] = [
                        'item_id' => $itemId,
                        'tag_id'  => $tagId,
                    ];
                }

                $this->db->table($this->table)->insertBatch($rows);
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Failed to synchronize item tags.');
            }

            $this->db->transCommit();

            return true;
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }
}