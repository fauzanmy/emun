<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Libraries\Tags\TagService;
use App\Models\ItemModel;
use InvalidArgumentException;
use Throwable;

/**
 * Saves an item row and its tags in one database transaction.
 *
 * Results:
 * - ['id' => int]                       saved
 * - ['errors' => array<string, string>] field errors for the form
 *                                       (model validation or tags)
 * - ['error' => string]                 general failure message
 *
 * Any failure rolls back both the item and its tags.
 */
final class ItemWriter
{
	public function __construct(
		private ItemModel $items,
		private ?TagService $tags = null
	) {
	}

	/**
	 * Insert a new item, then sync its tags unless $tagNames is null.
	 *
	 * @param array<string, mixed> $data
	 * @param list<string>|null    $tagNames     Tag names; null leaves the tags alone.
	 * @param bool                 $allowTagCreate Create tags that do not exist yet.
	 *
	 * @return array{id: int}|array{errors: array<string, string>}|array{error: string}
	 */
	public function create(array $data, ?array $tagNames, bool $allowTagCreate = false): array
	{
		return $this->persist(
			fn (): ?int => $this->items->insert($data)
				? (int) $this->items->getInsertID()
				: null,
			$tagNames,
			$allowTagCreate,
			'Failed to save item. Please try again.',
			static function (Throwable $e): void {
				log_message(
					'error',
					'Failed to create item or sync tags: {message}',
					['message' => $e->getMessage()]
				);
			}
		);
	}

	/**
	 * Update an item, then sync its tags unless $tagNames is null.
	 *
	 * @param array<string, mixed> $data
	 * @param list<string>|null    $tagNames     Tag names; null leaves the tags alone.
	 * @param bool                 $allowTagCreate Create tags that do not exist yet.
	 *
	 * @return array{id: int}|array{errors: array<string, string>}|array{error: string}
	 */
	public function update(int $id, array $data, ?array $tagNames, bool $allowTagCreate = false): array
	{
		return $this->persist(
			fn (): ?int => $this->items->update($id, $data) ? $id : null,
			$tagNames,
			$allowTagCreate,
			'Failed to update item. Please try again.',
			static function (Throwable $e): void {
				log_message(
					'error',
					'Failed to update item or synchronize tags: ' . $e->getMessage()
				);
			}
		);
	}

	/**
	 * @param callable(): ?int          $write     Returns the item ID, or null when the model rejected the data.
	 * @param list<string>|null         $tagNames
	 * @param callable(Throwable): void $logFailure
	 *
	 * @return array{id: int}|array{errors: array<string, string>}|array{error: string}
	 */
	private function persist(
		callable $write,
		?array $tagNames,
		bool $allowTagCreate,
		string $failureMessage,
		callable $logFailure
	): array {
		$db = db_connect();
		$db->transBegin();

		try {
			$id = $write();

			if ($id === null) {
				$errors = $this->items->errors();

				$db->transRollback();

				return ['errors' => $errors];
			}

			if (
				$tagNames !== null
				&& ! $this->tags()->syncItemTagNames($id, $tagNames, $allowTagCreate)
			) {
				$db->transRollback();

				return [
					'errors' => [
						'tags' => 'Failed to save item tags. Please try again.',
					],
				];
			}

			if ($db->transStatus() === false) {
				$db->transRollback();

				return ['error' => $failureMessage];
			}

			$db->transCommit();
		} catch (InvalidArgumentException $e) {
			// Unknown, too many or too long tag names: show the reason next to the tag field.
			$db->transRollback();

			return [
				'errors' => [
					'tags' => $e->getMessage(),
				],
			];
		} catch (Throwable $e) {
			$db->transRollback();

			$logFailure($e);

			return ['error' => $failureMessage];
		}

		return ['id' => $id];
	}

	private function tags(): TagService
	{
		return $this->tags ??= service('tags');
	}
}
