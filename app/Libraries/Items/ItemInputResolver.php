<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Tags\TagService;
use App\Models\CollectionModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;

/**
 * Reads and validates the item form fields that need the database or the
 * user's permissions: owner, collection, status and tags.
 *
 * Validation problems are returned as field errors for the form; a status
 * change the user is not allowed to make throws a 404, as before.
 */
final class ItemInputResolver
{
	private CollectionModel $collections;
	private ItemPolicy $policy;

	public function __construct(
		private IncomingRequest $request,
		?CollectionModel $collections = null,
		?ItemPolicy $policy = null
	) {
		$this->collections = $collections ?? new CollectionModel();
		$this->policy      = $policy ?? new ItemPolicy();
	}

	/**
	 * Read a POST field as a trimmed string. Non-string input becomes ''.
	 */
	public function string(string $key): string
	{
		$value = $this->request->getPost($key);

		return is_string($value) ? trim($value) : '';
	}

	/**
	 * The item owner.
	 *
	 * Users who may assign owners must post an active account; everyone
	 * else gets $fallbackOwnerId and any posted owner is ignored.
	 *
	 * @return array{owner_id: int}|array{errors: array<string, string>}
	 */
	public function owner(int $fallbackOwnerId): array
	{
		if (! auth()->user()->can('items.assign_owner')) {
			return ['owner_id' => $fallbackOwnerId];
		}

		$value = $this->string('owner_id');

		if (! ctype_digit($value) || (int) $value < 1) {
			return [
				'errors' => [
					'owner_id' => 'Please select a valid owner account.',
				],
			];
		}

		$ownerId = (int) $value;

		$ownerExists = db_connect()
			->table('users')
			->where('id', $ownerId)
			->where('active', 1)
			->countAllResults() > 0;

		if (! $ownerExists) {
			return [
				'errors' => [
					'owner_id' => 'Selected owner account does not exist or is not active.',
				],
			];
		}

		return ['owner_id' => $ownerId];
	}

	/**
	 * The posted collection ID, only when that collection exists and is
	 * not soft-deleted.
	 */
	public function collectionId(): ?int
	{
		$value = $this->string('collection_id');

		if ($value === '' || ! ctype_digit($value) || (int) $value < 1) {
			return null;
		}

		return $this->collections->find((int) $value) !== null
			? (int) $value
			: null;
	}

	/**
	 * Resolve the item status while enforcing transition permissions.
	 *
	 * Keeping the current status needs no extra permission. Publishing
	 * needs items.publish; leaving "published" or archiving needs
	 * items.unpublish. ItemModel validates the allowed values.
	 *
	 * @throws PageNotFoundException When the user may not make the change.
	 */
	public function status(string $requestedStatus, ?string $currentStatus = null): string
	{
		if ($currentStatus !== null && $requestedStatus === $currentStatus) {
			return $currentStatus;
		}

		if ($requestedStatus === 'published') {
			$this->policy->authorize('items.publish');
		} elseif ($currentStatus === 'published' || $requestedStatus === 'archived') {
			$this->policy->authorize('items.unpublish');
		}

		return $requestedStatus;
	}

	/**
	 * The posted tag names, or null when the user may not assign tags (the
	 * item's tags are then left alone). The field is one comma-separated
	 * string. allow_create says whether names with no tag may create one;
	 * unknown names are rejected when the tags are saved.
	 *
	 * @return array{tag_names: list<string>|null, allow_create: bool}|array{errors: array<string, string>}
	 */
	public function tagNames(): array
	{
		$user = auth()->user();

		if (! $user->can('tags.assign')) {
			return ['tag_names' => null, 'allow_create' => false];
		}

		$input = $this->request->getPost('tags') ?? '';

		if (! is_string($input)) {
			return [
				'errors' => [
					'tags' => 'Invalid tag input.',
				],
			];
		}

		return [
			'tag_names'    => TagService::parseTagNames($input),
			'allow_create' => $user->can('tags.create'),
		];
	}
}
