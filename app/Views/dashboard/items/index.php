<?php

/**
 * app/Views/dashboard/items/index.php
 * 
 * @var array<int, array<string, mixed>> $collections
 * @var array<int, array<string, mixed>> $items
 * @var \CodeIgniter\Pager\Pager $pager
 * @var string|null $keyword
 * @var int $collectionId
 * @var string $status
 * @var string $sort
 * @var string $view
 * @var bool $isTrashView
 * @var int $allCount
 * @var int $trashCount
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h1>Items</h1>

<p>

	<?php if (! $isTrashView) : ?>

		<strong>
			All (<?= $allCount ?>)
		</strong>

	<?php else : ?>

		<a href="<?= url_to('dashboard.items.index') ?>">
			All (<?= $allCount ?>)
		</a>

	<?php endif ?>

	|

	<?php if ($isTrashView) : ?>

		<strong>
			Trash (<?= $trashCount ?>)
		</strong>

	<?php else : ?>

		<a href="<?= url_to('dashboard.items.index') ?>?view=trash">
			Trash (<?= $trashCount ?>)
		</a>

	<?php endif ?>

</p>

<?php if (! $isTrashView) : ?>

	<ul>
		<li>
			<a href="<?= url_to('dashboard.items.create') ?>">Create Item</a>
		</li>
		<li>
			<a href="<?= url_to('dashboard.items.upload') ?>">Upload Files</a>
		</li>
	</ul>

<?php endif ?>

	<form method="get" class="search-form">

		<select name="collection">

			<option value="">
				All Collections
			</option>

			<?php foreach ($collections as $collection) : ?>

				<option
					value="<?= $collection['id'] ?>"
					<?= (int) ($collectionId ?? 0) === (int) $collection['id']
						? 'selected'
						: '' ?>
				>
					<?= esc($collection['name']) ?>
				</option>

			<?php endforeach ?>

		</select>

		<select name="status">

			<option value="">
				All Status
			</option>

			<option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>
				Draft
			</option>

			<option value="published" <?= $status === 'published' ? 'selected' : '' ?>>
				Published
			</option>

			<option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>
				Archived
			</option>

		</select>

		<select name="sort">

			<option value="" <?= $sort === '' ? 'selected' : '' ?>>
				Newest First
			</option>

			<option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>
				Oldest First
			</option>

			<option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>
				Title A-Z
			</option>

			<option value="title_desc" <?= $sort === 'title_desc' ? 'selected' : '' ?>>
				Title Z-A
			</option>

			<option value="date_desc" <?= $sort === 'date_desc' ? 'selected' : '' ?>>
				Date Newest
			</option>

			<option value="date_asc" <?= $sort === 'date_asc' ? 'selected' : '' ?>>
				Date Oldest
			</option>

		</select>

		<input
			type="search"
			name="q"
			value="<?= esc($keyword ?? '') ?>"
			placeholder="Search title or creator..."
		>

		<button type="submit">
			Filter
		</button>

		<?php if (
			! empty($keyword)
			|| ! empty($collectionId)
			|| ! empty($status)
			|| ! empty($sort)
		) : ?>

			<a href="<?= url_to('dashboard.items.index') ?>">
				Reset
			</a>

		<?php endif ?>

	</form>

	<hr>

	<?php if ($items === []) : ?>

		<p>No items found.</p>

	<?php else : ?>

		<form method="post"	action="<?= url_to('dashboard.items.bulk') ?>" id="bulk-form" style="display: none;">
			<?= csrf_field() ?>
		</form>

		<div class="bulk-action-container">

			<select
				name="action"
				form="bulk-form"
				required
			>

				<option value="">
					Bulk Action
				</option>

<?php if ($isTrashView) : ?>

	<option value="restore">
		Restore
	</option>

	<option value="force_delete">
		Delete Permanently
	</option>

<?php else : ?>

	<option value="publish">
		Publish
	</option>

	<option value="archive">
		Archive
	</option>

	<option value="delete">
		Delete
	</option>

<?php endif ?>

			</select>

			<button
				type="submit"
				form="bulk-form"
				onclick="return confirm('Apply bulk action to selected items?')"
			>
				Apply
			</button>

		</div>

		<table class="modern-table">

			<thead>

				<tr>

					<th>
						<input
							type="checkbox"
							id="select-all"
						>
					</th>

					<th>ID</th>
					<th>Title</th>
					<th>Collection</th>
					<th>Type</th>
					<th>Status</th>
					<th>Date</th>
					<th>Action</th>

				</tr>

			</thead>

			<tbody>

			<?php foreach ($items as $item) : ?>

				<tr>

					<td>

						<input
							type="checkbox"
							name="items[]"
							value="<?= $item['id'] ?>"
							class="item-checkbox"
							form="bulk-form"
						>

					</td>

					<td><?= esc($item['id']) ?></td>

					<td><?= esc($item['title']) ?></td>

					<td><?= esc($item['collection_name'] ?? '-') ?></td>

					<td><?= esc($item['item_type']) ?></td>

					<td><?= esc($item['status']) ?></td>

					<td><?= esc($item['item_date'] ?? '-') ?></td>

				<td class="action-cell">

					<?php if ($isTrashView) : ?>

						<form
							action="<?= url_to(
								'dashboard.items.restore',
								$item['id']
							) ?>"
							method="post"
							style="display:inline"
						>

							<?= csrf_field() ?>

							<button
								type="submit"
								onclick="return confirm('Restore this item?')"
							>
								Restore
							</button>

						</form>

						    <form
								action="<?= url_to(
									'dashboard.items.force-delete',
									$item['id']
								) ?>"
								method="post"
								style="display:inline"
							>

								<?= csrf_field() ?>

								<button
									type="submit"
									onclick="return confirm('Permanently delete this item? This cannot be undone.')"
								>
									Delete Permanently
								</button>

							</form>

					<?php else : ?>

						<a href="<?= url_to(
							'dashboard.items.show',
							$item['id']
						) ?>">
							View
						</a>

						<a href="<?= url_to(
							'dashboard.files.index',
							$item['id']
						) ?>">
							Files
						</a>

						<a href="<?= url_to(
							'dashboard.items.edit',
							$item['id']
						) ?>">
							Edit
						</a>

						<form
							action="<?= url_to(
								'dashboard.items.delete',
								$item['id']
							) ?>"
							method="post"
							style="display:inline"
						>

							<?= csrf_field() ?>

							<button
								type="submit"
								onclick="return confirm('Delete this item?')"
							>
								Delete
							</button>

						</form>

					<?php endif ?>

				</td>

				</tr>

			<?php endforeach ?>

			</tbody>

		</table>

		<?= $pager->links() ?>

	<?php endif ?>

</section>

<script>

document
	.getElementById('select-all')
	?.addEventListener(
		'change',
		function () {

			document
				.querySelectorAll('.item-checkbox')
				.forEach(
					function (checkbox) {

						checkbox.checked =
							document.getElementById(
								'select-all'
							).checked;
					}
				);
		}
	);

</script>

<?= $this->endSection() ?>