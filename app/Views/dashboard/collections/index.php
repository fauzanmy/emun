<?php

/** 
 * app/Views/dashboard/collections/index.php
 * 
 * @var array<int, array<string, mixed>> $collections 
 * @var array<int, array<string, mixed>> $collections
 * @var array<int, array<string, mixed>> $items
 */
?>

<?= $this->extend('dashboard/baseof') ?>
<?= $this->section('content') ?>

<section>

	<h1>Collections</h1>

	<p>
		<a href="<?= route_to('dashboard.collections.create') ?>">
			+ Create Collection
		</a>
	</p>

	<?php if (session('message')): ?>

		<div>

			<p>
				<?= esc(session('message')) ?>
			</p>

		</div>

	<?php endif ?>

	<?php if ($collections === []): ?>

		<p>
			No collections found.
		</p>

	<?php else: ?>

	<table class="modern-table">

		<thead>

			<tr>
				<th>ID</th>
				<th>Name</th>
				<th>Description</th>
				<th>Parent</th>
				<th>Visibility</th>
				<th>Sort</th>
				<th>Action</th>
			</tr>

		</thead>

		<tbody>

			<?php foreach ($collections as $collection): ?>

				<tr>

					<td>
						<?= esc($collection['id']) ?>
					</td>

					<td>
						<?= esc($collection['name']) ?>
					</td>

					<td>
						<?= esc(character_limiter(
							$collection['description'] ?? '',
							50
						)) ?>
					</td>

					<td>

						<?php if (! empty($collection['parent_id'])): ?>

							#<?= esc($collection['parent_id']) ?>

						<?php else: ?>

							—

						<?php endif ?>

					</td>

					<td>
						<?= esc($collection['visibility']) ?>
					</td>

					<td>
						<?= esc($collection['sort_order']) ?>
					</td>

					<td class="action-cell">
						<a href="<?= route_to('dashboard.collections.edit', $collection['id']) ?>">
							Edit
						</a>

						<form action="<?= route_to('dashboard.collections.delete', $collection['id']) ?>" method="post">
							<?= csrf_field() ?>
							<button type="submit" onclick="return confirm('Delete this collection?')">
								Delete
							</button>
						</form>
					</td>

				</tr>

			<?php endforeach ?>

		</tbody>

	</table>

<?php endif ?>

</section>

<?= $this->endSection() ?>