<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class TagModel extends Model
{
    protected $table         = 'tags';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = '';
    protected $returnType    = 'array';

    protected $allowedFields = [
        'name',
        'slug',
    ];

    protected $validationRules = [
        'name' => 'required|string|max_length[100]|is_unique[tags.name,id,{id}]',
        'slug' => 'required|string|max_length[120]|is_unique[tags.slug,id,{id}]',
    ];

    /**
     * Generate a unique slug for a tag.
     */
    public function generateUniqueSlug(
        string $name,
        ?int $ignoreId = null
    ): string {
        $original = url_title(trim($name), '-', true);

        if ($original === '') {
            $original = 'tag';
        }

        // Keep the slug within the database column limit.
        $original = substr($original, 0, 120);
        $slug     = $original;
        $counter  = 1;

        while (true) {
            $builder = $this->db->table($this->table)
                ->where('slug', $slug);

            if ($ignoreId !== null) {
                $builder->where('id !=', $ignoreId);
            }

            if ($builder->countAllResults() === 0) {
                return $slug;
            }

            $suffix = '-' . $counter++;
            $slug   = substr($original, 0, 120 - strlen($suffix)) . $suffix;
        }
    }
}