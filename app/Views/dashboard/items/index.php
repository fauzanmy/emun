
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

$user = auth()->user();

// Item permissions
$canCreate = $user->can('items.create');

$canEdit = $user->can('items.edit.all')
	|| $user->can('items.edit.own');

$canDelete = $user->can('items.delete');
$canPublish = $user->can('items.publish');
$canArchive = $user->can('items.unpublish');

$canRestore = $user->can('items.restore');
$canForceDelete = $user->can('items.force_delete');
$canBulk = $user->can('items.bulk');

// File permissions
$canManageFiles = $user->can('files.manage.all')
	|| $user->can('files.manage.own');

$canUploadBatch = $user->can('files.upload.batch');

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h1>Items</h1>

	<!-- Item Views -->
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

	<!-- Create and Upload Actions -->
	<?php if (! $isTrashView) : ?>

		<ul>

			<?php if ($canCreate) : ?>
				<li>
					<a href="<?= url_to('dashboard.items.create') ?>">
						Create Item
					</a>
				</li>
			<?php endif ?>

			<?php if ($canUploadBatch) : ?>
				<li>
					<a href="<?= url_to('dashboard.items.upload') ?>">
						Upload Files
					</a>
				</li>
			<?php endif ?>

		</ul>

	<?php endif ?>

	<!-- Search and Filters -->
	<form method="get" class="search-form">

		<select name="collection">

			<option value="">
				All Collections
			</option>

			<?php foreach ($collections as $collection) : ?>

				<option
					value="<?= esc($collection['id']) ?>"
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

		<?php if ($isTrashView) : ?>
			<input type="hidden" name="view" value="trash">
		<?php endif ?>

		<button type="submit">
			Filter
		</button>

		<?php if (
			! empty($keyword)
			|| ! empty($collectionId)
			|| ! empty($status)
			|| ! empty($sort)
		) : ?>

			<a href="<?= url_to('dashboard.items.index') ?><?= $isTrashView ? '?view=trash' : '' ?>">
				Reset
			</a>

		<?php endif ?>

	</form>

	<hr>

	<?php if ($items === []) : ?>

		<p>No items found.</p>

	<?php else : ?>

		<!-- Bulk Action Form -->
		<?php if ($canBulk) : ?>

			<form
				method="post"
				action="<?= url_to('dashboard.items.bulk') ?>"
				id="bulk-form"
				style="display: none;"
			>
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

						<?php if ($canRestore) : ?>
							<option value="restore">
								Restore
							</option>
						<?php endif ?>

						<?php if ($canForceDelete) : ?>
							<option value="force_delete">
								Delete Permanently
							</option>
						<?php endif ?>

						<?php else : ?>

							<?php if ($canPublish) : ?>
								<option value="publish">
									Publish
								</option>
							<?php endif ?>

							<?php if ($canArchive) : ?>
								<option value="archive">
									Archive
								</option>
							<?php endif ?>

							<?php if ($canDelete) : ?>
								<option value="delete">
									Delete
								</option>
							<?php endif ?>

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

		<?php endif ?>

		<!-- Items Table -->
		<table class="modern-table">

			<thead>

				<tr>

					<?php if ($canBulk) : ?>
						<th>
							<input
								type="checkbox"
								id="select-all"
							>
						</th>
					<?php endif ?>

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

						<?php if ($canBulk) : ?>
							<td>
								<input
									type="checkbox"
									name="items[]"
									value="<?= esc($item['id']) ?>"
									class="item-checkbox"
									form="bulk-form"
								>
							</td>
						<?php endif ?>

						<td>
							<?= esc($item['id']) ?>
						</td>

						<td>
							<?= esc($item['title']) ?>
						</td>

						<td>
							<?= esc($item['collection_name'] ?? '-') ?>
						</td>

						<td>
							<?= esc($item['item_type']) ?>
						</td>

						<td>
							<?= esc($item['status']) ?>
						</td>

						<td>
							<?= esc($item['item_date'] ?? '-') ?>
						</td>

						<td class="action-cell">

							<?php if ($isTrashView) : ?>

								<?php if ($canRestore) : ?>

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

								<?php endif ?>

								<?php if ($canForceDelete) : ?>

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

								<?php endif ?>

								<?php if (! $canRestore && ! $canForceDelete) : ?>
									-
								<?php endif ?>

							<?php else : ?>

								<a href="<?= url_to(
									'dashboard.items.show',
									$item['id']
								) ?>">
									View
								</a>

								<?php if ($canManageFiles) : ?>

									<a href="<?= url_to(
										'dashboard.files.index',
										$item['id']
									) ?>">
										Files
									</a>

								<?php endif ?>

								<?php if ($canEdit) : ?>

									<a href="<?= url_to(
										'dashboard.items.edit',
										$item['id']
									) ?>">
										Edit
									</a>

								<?php endif ?>

								<?php if ($canDelete) : ?>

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

							<?php endif ?>

						</td>

					</tr>

				<?php endforeach ?>

			</tbody>

		</table>

		<?= $pager->links() ?>

	<?php endif ?>

</section>

<?php if ($canBulk) : ?>

	<script>
		document
			.getElementById('select-all')
			?.addEventListener('change', function () {

				document
					.querySelectorAll('.item-checkbox')
					.forEach(function (checkbox) {

						checkbox.checked = this.checked;

					}, this);

			});
	</script>

<?php endif ?>

<?= $this->endSection() ?>
