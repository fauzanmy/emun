<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use CodeIgniter\HTTP\IncomingRequest;

/**
 * Filters for the dashboard item list, read from the query string.
 *
 * Values are kept as submitted (trimmed); ItemListQuery decides which
 * ones are applied, so the view can echo them back unchanged.
 */
final class ItemListFilters
{
	public const STATUSES = ['draft', 'published', 'archived'];

	public function __construct(
		public readonly string $keyword = '',
		public readonly int $collectionId = 0,
		public readonly string $status = '',
		public readonly string $sort = '',
		public readonly string $view = '',
	) {
	}

	public static function fromRequest(IncomingRequest $request): self
	{
		$get = static function (string $key) use ($request): string {
			$value = $request->getGet($key);

			return is_string($value) ? trim($value) : '';
		};

		return new self(
			keyword: $get('q'),
			collectionId: (int) $get('collection'),
			status: $get('status'),
			sort: $get('sort'),
			view: $get('view'),
		);
	}

	public function isTrashView(): bool
	{
		return $this->view === 'trash';
	}

	/**
	 * The status to filter on, or null when the value is not a known status.
	 */
	public function statusFilter(): ?string
	{
		return in_array($this->status, self::STATUSES, true)
			? $this->status
			: null;
	}
}
