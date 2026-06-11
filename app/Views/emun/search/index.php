<?php
/**
 * @file app/Views/emun/search/index.php
 *
 * @var string $keyword
 * @var int $collectionId
 * @var string $sort
 *
 * @var array<int, array<string, mixed>> $collections
 * @var array<int, array<string, mixed>> $items
 *
 * @var \CodeIgniter\Pager\Pager $pager
 *
 * @var array<string, mixed> $collection
 * @var array<string, mixed> $item
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<title>Search Repository</title>
</head>
<body>

    <p>
        <a href="<?= route_to('emun.home') ?>">
            ← Collections
        </a>
    </p>

	<h1>Search Repository</h1>

	<form
		method="get"
		action="<?= route_to('emun.search') ?>"
	>

		<p>

			<label for="q">
				Keyword
			</label>

			<br>

			<input
				id="q"
				type="search"
				name="q"
				value="<?= esc($keyword) ?>"
				placeholder="Search repository..."
			>

		</p>

		<p>

			<label for="collection">
				Collection
			</label>

			<br>

			<select
				id="collection"
				name="collection"
			>

				<option value="">
					All Collections
				</option>

				<?php foreach ($collections as $collection) : ?>

					<option
						value="<?= $collection['id'] ?>"
						<?= $collectionId === (int) $collection['id']
							? 'selected'
							: '' ?>
					>
						<?= esc($collection['name']) ?>
					</option>

				<?php endforeach ?>

			</select>

		</p>

		<p>

			<label for="sort">
				Sort By
			</label>

			<br>

			<select
				id="sort"
				name="sort"
			>

				<option
					value=""
					<?= $sort === ''
						? 'selected'
						: '' ?>
				>
					Newest First
				</option>

				<option
					value="oldest"
					<?= $sort === 'oldest'
						? 'selected'
						: '' ?>
				>
					Oldest First
				</option>

				<option
					value="title_asc"
					<?= $sort === 'title_asc'
						? 'selected'
						: '' ?>
				>
					Title A-Z
				</option>

				<option
					value="title_desc"
					<?= $sort === 'title_desc'
						? 'selected'
						: '' ?>
				>
					Title Z-A
				</option>

				<option
					value="views"
					<?= $sort === 'views'
						? 'selected'
						: '' ?>
				>
					Most Viewed
				</option>

				<option
					value="downloads"
					<?= $sort === 'downloads'
						? 'selected'
						: '' ?>
				>
					Most Downloaded
				</option>

			</select>

		</p>

		<p>

			<button type="submit">
				Search
			</button>

			<a href="<?= route_to('emun.search') ?>">
				Reset
			</a>

		</p>

	</form>

	<?php if ($keyword !== '') : ?>

		<p>

			Search result for:

			<strong>
				<?= esc($keyword) ?>
			</strong>

		</p>

	<?php endif ?>

	<?php if ($items === []) : ?>

		<p>No items found.</p>

	<?php else : ?>

		<p>
			Found <?= count($items) ?> item(s).
		</p>

		<hr>

		<?php foreach ($items as $item) : ?>

			<article>

				<h2>

					<a href="<?= route_to(
						'emun.items.show',
						$item['slug'] ?: $item['ulid']
					) ?>">

						<?= esc($item['title']) ?>

					</a>

				</h2>

				<?php if (! empty($item['creator'])) : ?>

					<p>

						<strong>Creator:</strong>

						<?= esc($item['creator']) ?>

					</p>

				<?php endif ?>

				<?php if (! empty($item['collection_name'])) : ?>

					<p>

						<strong>Collection:</strong>

						<?= esc($item['collection_name']) ?>

					</p>

				<?php endif ?>

				<?php if (isset($item['view_count'])) : ?>

					<p>

						<strong>Views:</strong>

						<?= (int) $item['view_count'] ?>

					</p>

				<?php endif ?>

				<?php if (isset($item['download_count'])) : ?>

					<p>

						<strong>Downloads:</strong>

						<?= (int) $item['download_count'] ?>

					</p>

				<?php endif ?>

			</article>

			<hr>

		<?php endforeach ?>

		<?= $pager->links() ?>

	<?php endif ?>

</body>
</html>