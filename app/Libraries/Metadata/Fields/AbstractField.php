<?php

declare(strict_types=1);

namespace App\Libraries\Metadata\Fields;

/**
 * Shared helpers for metadata field type components.
 */
abstract class AbstractField implements FieldTypeInterface
{
    /**
     * Escape HTML output.
     */
    protected function escape(string $value): string
    {
        return htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * Count characters, including multibyte UTF-8 characters.
     */
    protected function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }
}
