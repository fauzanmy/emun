<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\ItemTypes;

/**
 * Resolves item types (kind of repository objects).
 *
 * Metadata schema management and metadata validation are handled
 * by the Metadata library.
 */
class ItemMetadataService
{
    private ItemTypes $config;

    public function __construct(?ItemTypes $config = null)
    {
        $this->config = $config ?? config(ItemTypes::class);
    }

    /**
     * Resolve an item type, falling back when the submitted value is unknown.
     */
    public function resolveType(
        mixed $type,
        string $fallback = 'document'
    ): string {
        $types = $this->config->types;

        if (is_string($type) && array_key_exists($type, $types)) {
            return $type;
        }

        return array_key_exists($fallback, $types)
            ? $fallback
            : 'document';
    }
}