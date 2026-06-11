<?php
/**
 * @file app/Views/emun/search/index.php
 *
 * @var string $keyword
 * @var array<int, array<string, mixed>> $items
 * @var \CodeIgniter\Pager\Pager $pager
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

<h1>Search Repository</h1>

<form
	method="get"
	action="<?= route_to('emun.search') ?>"
>
	<input
		type="search"
		name="q"
		value="<?= esc($keyword) ?>"
		placeholder="Search repository..."
	>

	<button type="submit">
		Search
	</button>
</form>

<?php if ($keyword !== '') : ?>

	<p>
		Search result for:
		<strong><?= esc($keyword) ?></strong>
	</p>

<?php endif ?>

<?php if ($items === []) : ?>

	<p>No items found.</p>

<?php else : ?>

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
					Creator:
					<?= esc($item['creator']) ?>
				</p>
			<?php endif ?>

			<p>
				Collection:
				<?= esc($item['collection_name']) ?>
			</p>

		</article>

		<hr>

	<?php endforeach ?>

<?php endif ?>

<?= $pager->links() ?>

</body>
</html>