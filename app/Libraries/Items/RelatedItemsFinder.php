<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\Database\BaseBuilder;

/**
 * Finds items related to a given item that the visitor may read.
 *
 * Works like a light WordPress "related posts" without extra tables:
 *
 * 1. Collect a small candidate pool with index-backed queries:
 *    items sharing tags first, then the newest items of the same collection.
 * 2. Score the candidates in PHP using tags, metadata (creators,
 *    contributors, subjects, language), title/description keywords
 *    and the collection.
 *
 * Never scans the whole items table: at most two pool queries
 * plus one batched thumbnail query.
 */
class RelatedItemsFinder
{
	/**
	 * Number of candidates scored in PHP.
	 */
	private const POOL_SIZE = 40;

	/**
	 * Score weights.
	 */
	private const WEIGHT_TAG        = 3.0;
	private const WEIGHT_PERSON     = 3.0;
	private const WEIGHT_SUBJECT    = 2.0;
	private const WEIGHT_KEYWORD    = 1.0;
	private const WEIGHT_LANGUAGE   = 0.5;
	private const WEIGHT_COLLECTION = 1.0;

	/**
	 * Cap for keyword points so long descriptions do not dominate.
	 */
	private const MAX_KEYWORD_POINTS = 5.0;

	/**
	 * Shortest keyword taken from titles and descriptions.
	 */
	private const MIN_KEYWORD_LENGTH = 3;

	/**
	 * Common words ignored as keywords (Indonesian and English).
	 */
	private const STOP_WORDS = [
		'dan', 'yang', 'untuk', 'dari', 'dengan', 'pada', 'dalam', 'atau',
		'ini', 'itu', 'oleh', 'sebagai', 'tentang', 'para', 'akan', 'tidak',
		'the', 'and', 'for', 'with', 'from', 'this', 'that', 'into', 'about',
		'are', 'was', 'were', 'has', 'have', 'its', 'not', 'but', 'you',
	];

	/**
	 * Columns needed to score and to render a card.
	 */
	private const COLUMNS = [
		'items.id',
		'items.ulid',
		'items.slug',
		'items.title',
		'items.description',
		'items.item_type',
		'items.collection_id',
		'items.metadata',
		'items.created_at',
	];

	public function __construct(
		private readonly ItemModel $itemModel = new ItemModel(),
		private readonly ItemFileModel $fileModel = new ItemFileModel()
	) {
	}

	/**
	 * @param array<string, mixed> $item   The current (already readable) item.
	 * @param list<int>            $tagIds Tag IDs of the current item.
	 * @return list<array<string, mixed>> Card rows with a 'thumbnail' key.
	 */
	public function find(array $item, array $tagIds, int $limit = 6): array
	{
		if ($limit < 1) {
			return [];
		}

		$candidates = $this->collectCandidates($item, $tagIds, max($limit, self::POOL_SIZE));

		if ($candidates === []) {
			return [];
		}

		$related = array_slice($this->rank($item, $candidates), 0, $limit);

		return $this->attachThumbnails($related);
	}

	/*
	|--------------------------------------------------------------------------
	| Candidate pool
	|--------------------------------------------------------------------------
	*/

	/**
	 * @param list<int> $tagIds
	 * @return list<array<string, mixed>>
	 */
	private function collectCandidates(array $item, array $tagIds, int $poolSize): array
	{
		$itemId     = (int) $item['id'];
		$candidates = $this->findByTags($itemId, $tagIds, $poolSize);
		$missing    = $poolSize - count($candidates);

		if ($missing > 0 && ! empty($item['collection_id'])) {
			$exclude = array_merge([$itemId], array_column($candidates, 'id'));

			$candidates = array_merge(
				$candidates,
				$this->findByCollection((int) $item['collection_id'], $exclude, $missing)
			);
		}

		return $candidates;
	}

	/**
	 * Items ranked by the number of tags shared with the current item.
	 *
	 * @param list<int> $tagIds
	 * @return list<array<string, mixed>>
	 */
	private function findByTags(int $itemId, array $tagIds, int $limit): array
	{
		$tagIds = array_values(array_unique(array_filter(
			array_map('intval', $tagIds),
			static fn (int $id): bool => $id > 0
		)));

		if ($tagIds === []) {
			return [];
		}

		return $this->publicBuilder()
			->select('COUNT(item_tags.tag_id) AS shared_tags', false)
			->join('item_tags', 'item_tags.item_id = items.id', 'inner')
			->whereIn('item_tags.tag_id', $tagIds)
			->where('items.id !=', $itemId)
			// Every selected column depends on the primary key; grouping by it
			// alone also keeps the JSON column out of GROUP BY.
			->groupBy('items.id')
			->orderBy('shared_tags', 'DESC')
			->orderBy('items.created_at', 'DESC')
			->orderBy('items.id', 'DESC')
			->limit($limit)
			->get()
			->getResultArray();
	}

	/**
	 * Newest items from the same collection.
	 *
	 * @param list<int|string> $excludeIds
	 * @return list<array<string, mixed>>
	 */
	private function findByCollection(int $collectionId, array $excludeIds, int $limit): array
	{
		return $this->publicBuilder()
			->where('items.collection_id', $collectionId)
			->whereNotIn('items.id', array_map('intval', $excludeIds))
			->orderBy('items.created_at', 'DESC')
			->orderBy('items.id', 'DESC')
			->limit($limit)
			->get()
			->getResultArray();
	}

	/**
	 * Base query limited to items the current visitor may read.
	 */
	private function publicBuilder(): BaseBuilder
	{
		$builder = $this->itemModel->db
			->table('items')
			->select(self::COLUMNS)
			->join('collections', 'collections.id = items.collection_id', 'inner');

		// Single source of truth for frontend visibility.
		return $this->itemModel->scopeVisible($builder);
	}

	/*
	|--------------------------------------------------------------------------
	| Scoring
	|--------------------------------------------------------------------------
	*/

	/**
	 * Sort candidates by score, then newest first.
	 *
	 * @param list<array<string, mixed>> $candidates
	 * @return list<array<string, mixed>>
	 */
	private function rank(array $item, array $candidates): array
	{
		$source = $this->profile($item);

		foreach ($candidates as &$candidate) {
			$candidate['related_score'] = $this->score($source, $this->profile($candidate), $candidate);
		}

		unset($candidate);

		usort($candidates, static fn (array $a, array $b): int => [
			$b['related_score'],
			(string) $b['created_at'],
			(int) $b['id'],
		] <=> [
			$a['related_score'],
			(string) $a['created_at'],
			(int) $a['id'],
		]);

		return $candidates;
	}

	/**
	 * @param array<string, mixed> $source
	 * @param array<string, mixed> $target
	 * @param array<string, mixed> $candidate
	 */
	private function score(array $source, array $target, array $candidate): float
	{
		$score = self::WEIGHT_TAG * (int) ($candidate['shared_tags'] ?? 0);

		$score += self::WEIGHT_PERSON * $this->overlap($source['people'], $target['people']);
		$score += self::WEIGHT_SUBJECT * $this->overlap($source['subjects'], $target['subjects']);
		$score += min(
			self::MAX_KEYWORD_POINTS,
			self::WEIGHT_KEYWORD * $this->overlap($source['keywords'], $target['keywords'])
		);

		if ($source['language'] !== '' && $source['language'] === $target['language']) {
			$score += self::WEIGHT_LANGUAGE;
		}

		if ($source['collection'] !== 0 && $source['collection'] === $target['collection']) {
			$score += self::WEIGHT_COLLECTION;
		}

		return $score;
	}

	/**
	 * Comparable features of an item; sets are keyed by value.
	 *
	 * @return array{
	 *     people: array<string, true>,
	 *     subjects: array<string, true>,
	 *     keywords: array<string, true>,
	 *     language: string,
	 *     collection: int
	 * }
	 */
	private function profile(array $item): array
	{
		$metadata = $this->decodeMetadata($item['metadata'] ?? null);

		$people = [];

		foreach (['creators', 'contributors'] as $field) {
			foreach ((array) ($metadata[$field] ?? []) as $person) {
				$name = is_array($person) ? ($person['name'] ?? null) : $person;

				if (is_string($name) && ($name = $this->normalize($name)) !== '') {
					$people[$name] = true;
				}
			}
		}

		$subjects = [];

		foreach ($this->splitList($metadata['subjects'] ?? null) as $subject) {
			$subjects[$subject] = true;
		}

		$language = $metadata['language'] ?? '';

		return [
			'people'     => $people,
			'subjects'   => $subjects,
			'keywords'   => $this->keywords(
				($item['title'] ?? '') . ' ' . ($item['description'] ?? '')
			),
			'language'   => is_string($language) ? $this->normalize($language) : '',
			'collection' => (int) ($item['collection_id'] ?? 0),
		];
	}

	/**
	 * @param array<string, true> $a
	 * @param array<string, true> $b
	 */
	private function overlap(array $a, array $b): int
	{
		return $a === [] || $b === [] ? 0 : count(array_intersect_key($a, $b));
	}

	/**
	 * Distinct, meaningful words of a text.
	 *
	 * @return array<string, true>
	 */
	private function keywords(string $text): array
	{
		$words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$stop  = array_flip(self::STOP_WORDS);
		$set   = [];

		foreach ($words as $word) {
			if (mb_strlen($word) >= self::MIN_KEYWORD_LENGTH && ! isset($stop[$word])) {
				$set[$word] = true;
			}
		}

		return $set;
	}

	/**
	 * Split a subject list given as text ("a, b; c") or as an array.
	 *
	 * @return list<string>
	 */
	private function splitList(mixed $value): array
	{
		if (is_string($value)) {
			$value = preg_split('/[,;|\n]+/', $value) ?: [];
		}

		if (! is_array($value)) {
			return [];
		}

		$result = [];

		foreach ($value as $entry) {
			if (is_string($entry) && ($entry = $this->normalize($entry)) !== '') {
				$result[] = $entry;
			}
		}

		return $result;
	}

	private function normalize(string $value): string
	{
		return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decodeMetadata(mixed $metadata): array
	{
		if (is_array($metadata)) {
			return $metadata;
		}

		if (! is_string($metadata) || $metadata === '') {
			return [];
		}

		$decoded = json_decode($metadata, true);

		return is_array($decoded) ? $decoded : [];
	}

	/*
	|--------------------------------------------------------------------------
	| Output
	|--------------------------------------------------------------------------
	*/

	/**
	 * Drop scoring-only fields and attach public thumbnails.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private function attachThumbnails(array $items): array
	{
		$thumbnails = $this->fileModel->findPublicThumbnails(
			array_column($items, 'id')
		);

		foreach ($items as &$row) {
			unset($row['metadata'], $row['shared_tags'], $row['related_score']);

			$row['thumbnail'] = $thumbnails[(int) $row['id']] ?? null;
		}

		unset($row);

		return $items;
	}
}
