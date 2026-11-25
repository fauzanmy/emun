<?php

/**
 * @file app/Views/dashboard/items/edit.php
 * 
 * @var array<string, mixed> $item
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<int, string>> $metadataFields
 * @var array<string, array<int, string>> $availableMedia
 * @var array<string, array<int, string>> $owners
 * @var string $selectedSchema
 */
$metadata = [];

if (! empty($item['metadata'])) {
	$metadata = json_decode($item['metadata'], true) ?? [];
}

$selectedSchema = old(
	'metadata_schema',
	$item['metadata_schema']
		?? $item['item_type']
		?? 'general'
);

if (! array_key_exists($selectedSchema, $itemTypes)) {
	$selectedSchema = 'general';
}

$canAssignOwner = auth()->user()->can('items.assign_owner');
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<p>
		<a href="<?= url_to('dashboard.items.index') ?>">
			&larr; Back to Items
		</a>
	</p>

	<h1>Edit Item</h1>

	<form
		action="<?= url_to('dashboard.items.update', $item['id']) ?>"
		method="post" enctype="multipart/form-data">

		<?= csrf_field() ?>

		<p>
			<label>Collection</label><br>

			<select name="collection_id">
				<option value="">
					Select Collection
				</option>

				<?php foreach ($collections as $collection): ?>
					<option
						value="<?= esc($collection['id']) ?>"
						<?= (int) old('collection_id', $item['collection_id'] ?? 0) === (int) $collection['id']
							? 'selected'
							: '' ?>>
						<?= esc($collection['name']) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<p>
			<label>Title</label><br>

			<input
				type="text"
				name="title"
				value="<?= old('title', $item['title']) ?>"
				required>
		</p>

		<p>
			<label>Description</label><br>

			<textarea
				name="description"
				rows="3"
				maxlength="200"
			><?= old('description', $item['description'] ?? '') ?></textarea>

			<br>

			<small>
				Short description. Maximum 200 characters.
			</small>
		</p>

		<?php if ($canAssignOwner): ?>

			<?php
			$selectedOwner = old(
				'owner_id',
				$item['owner_id'] ?? ''
			);
			?>

			<p>
				<label for="owner_id">Owner Account</label><br>

				<select
					name="owner_id"
					id="owner_id"
					data-owner-account>

					<option value="">No Emun account</option>

					<?php foreach ($owners as $owner): ?>
						<option
							value="<?= esc($owner['id']) ?>"
							<?= (string) $selectedOwner === (string) $owner['id']
								? 'selected'
								: '' ?>>
							<?= esc($owner['username']) ?>
						</option>
					<?php endforeach ?>
				</select>
			</p>

			<p>
				<label for="creator">Owner Name (Manual)</label><br>

				<input
					type="text"
					name="creator"
					id="creator"
					maxlength="255"
					value="<?= esc(old('creator', $item['creator'] ?? '')) ?>"
					data-owner-manual>

				<small>
					Fill this field when the owner does not have an Emun account.
				</small>
			</p>

		<?php endif ?>

		<p>
			<label>Cover Image</label><br>

			<?php if (! empty($coverImage)) : ?>

				<img
					src="<?= esc(
						url_to('dashboard.items.thumbnail', $item['id'])
						. '?v=' . $coverImage['id']
					) ?>"
					alt="<?= esc($item['title']) ?>"
					style="max-width: 240px; height: auto;"
				>

				<br>

				<small>
					<?= esc($coverImage['original_name']) ?>
				</small>

				<?php if (! empty($manualCover)) : ?>

					<br>

					<label>
						<input
							type="checkbox"
							name="remove_cover"
							value="1"
						>
						Remove manual cover
					</label>

				<?php else : ?>

					<br>

					<small>
						Automatically generated from the original image.
					</small>

				<?php endif ?>

			<?php else : ?>

				<p>No cover image available.</p>

			<?php endif ?>

			<br>

			<label for="cover-upload">
				<?= ! empty($manualCover)
					? 'Replace Cover'
					: 'Upload Cover' ?>
			</label>

			<br>

			<input
				type="file"
				id="cover-upload"
				name="cover"
				accept="image/jpeg,image/png,image/webp"
			>

			<br>

			<small>
				JPEG, PNG, or WebP. Maximum size: 10 MB.
				Upload a new image to replace the current cover.
			</small>
		</p>

		<p>
			<label for="library_file_id">
				Choose from Media Library
			</label>
			<br>

			<select
				name="library_file_id"
				id="library_file_id">

				<option value="">
					Do not change current cover
				</option>

				<?php foreach ($availableMedia as $media): ?>
					<option value="<?= esc($media['id']) ?>">
						<?= esc($media['original_name']) ?>
						— from
						<?= esc($media['source_item_title']) ?>
					</option>
				<?php endforeach ?>
			</select>

			<br>

			<small>
				Select an existing manual thumbnail from another item.
				The selected media will be attached without copying the
				physical file.
				Uploading a new cover takes priority over this selection.
			</small>
		</p>

		<p>
			<label>Item Type</label><br>

			<select
				name="item_type"
				data-item-type>
				<?php foreach ($itemTypes as $value => $label) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedSchema === $value
							? 'selected'
							: '' ?>>
						<?= esc($label) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<p>
			<label>Metadata Schema</label><br>

			<select
				name="metadata_schema"
				data-item-schema>
				<?php foreach ($itemTypes as $value => $label) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedSchema === $value
							? 'selected'
							: '' ?>>
						<?= esc($label) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<h3>Metadata</h3>

		<?php foreach ($metadataFields as $itemType => $fields) : ?>
			<div
				data-metadata-group="<?= esc($itemType) ?>"
				<?= $selectedSchema === $itemType ? '' : 'hidden' ?>>
				<?php foreach ($fields as $field) : ?>
					<p>
						<label>
							<?= esc(ucwords(str_replace('_', ' ', $field))) ?>
						</label>
						<br>

						<input
							type="text"
							name="metadata[<?= esc($field) ?>]"
							value="<?= esc(old('metadata.' . $field, $metadata[$field] ?? '')) ?>"
							<?= $selectedSchema === $itemType ? '' : 'disabled' ?>>
					</p>
				<?php endforeach ?>
			</div>
		<?php endforeach ?>

		<p>
			<label>Item Date</label><br>

			<input
				type="date"
				name="item_date"
				value="<?= old('item_date', $item['item_date']) ?>">
		</p>

		<p>
			<label>Status</label><br>

			<select name="status">
				<?php foreach (['draft', 'published', 'archived'] as $status) : ?>
					<option
						value="<?= esc($status) ?>"
						<?= old('status', $item['status']) === $status
							? 'selected'
							: '' ?>>
						<?= esc(ucfirst($status)) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<button type="submit">
			Update
		</button>
	</form>
</section>

<script>

	(function () {
		const input = document.querySelector('[data-cover-input]');
		const preview = document.querySelector('[data-cover-preview]');
		const empty = document.querySelector('[data-cover-empty]');

		if (!input || !preview) {
			return;
		}

		let previewUrl = null;

		input.addEventListener('change', function () {
			const file = input.files[0];

			if (!file) {
				return;
			}

			if (previewUrl) {
				URL.revokeObjectURL(previewUrl);
			}

			previewUrl = URL.createObjectURL(file);

			preview.src = previewUrl;
			preview.style.display = 'block';

			if (empty) {
				empty.style.display = 'none';
			}
		});
	}());


	(function () {
		const accountSelect = document.querySelector('[data-owner-account]');
		const manualInput = document.querySelector('[data-owner-manual]');

		if (!accountSelect || !manualInput) {
			return;
		}

		function syncOwnerFields() {
			const hasAccount = accountSelect.value !== '';

			manualInput.disabled = hasAccount;
			manualInput.required = !hasAccount;

			if (hasAccount) {
				manualInput.value = '';
			}
		}

		accountSelect.addEventListener('change', syncOwnerFields);

		syncOwnerFields();
	}());

	(function() {
		const typeSelect = document.querySelector('[data-item-schema]');
		const groups = document.querySelectorAll('[data-metadata-group]');

		if (!typeSelect || groups.length === 0) {
			return;
		}

		function syncMetadataFields() {
			const activeValues = {};

			groups.forEach(function(group) {
				group.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)')
					.forEach(function(input) {
						activeValues[input.name] = input.value;
					});
			});

			groups.forEach(function(group) {
				const isActive = group.dataset.metadataGroup === typeSelect.value;

				group.hidden = !isActive;

				group.querySelectorAll('input, select, textarea').forEach(function(input) {
					input.disabled = !isActive;

					if (isActive && Object.prototype.hasOwnProperty.call(activeValues, input.name)) {
						input.value = activeValues[input.name];
					}
				});
			});
		}

		typeSelect.addEventListener('change', syncMetadataFields);
		syncMetadataFields();
	}());
</script>

<?= $this->endSection() ?>