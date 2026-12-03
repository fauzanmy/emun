<?php

/**
 * @file app/Views/dashboard/items/edit.php
 * 
 * @var array<string, mixed> $item
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<int, string>> $metadataFields
 * @var bool $canUseLibrary
 * @var int $coverUsageCount
 * @var array<string, array<int, string>> $owners
 * @var array<string, string> $schemaLabels
 */
$metadata = [];

if (! empty($item['metadata'])) {
	$metadata = json_decode($item['metadata'], true) ?? [];
}

$selectedSchema = old('metadata_schema', $item['metadata_schema'] ?? 'general');

if (! array_key_exists($selectedSchema, $schemaLabels)) {
	$selectedSchema = 'general';
}

$selectedType = old(
	'item_type',
	$item['item_type'] ?? 'document'
);

if (! array_key_exists($selectedType, $itemTypes)) {
	$selectedType = 'document';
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
					required>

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
						Remove manual cover from this item
					</label>

					<br>

					<small>
						<?php if ((int) $coverUsageCount > 1) : ?>
							Also used by <?= (int) $coverUsageCount - 1 ?>
							other item(s). Removing it here keeps the file for them.
						<?php else : ?>
							No other active item uses this image. Removing it may
							delete the file from storage.
						<?php endif ?>
					</small>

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
				JPEG, PNG, or WebP. Maximum size: 100 MB.
				Upload a new image to replace the current cover.
			</small>
		</p>

				<?php if ($canUseLibrary) : ?>
		<p>
			<button type="button" data-media-open>
				Choose from Media Library
			</button>

			<input type="hidden" name="library_file_id" id="library_file_id" value="">

			<span data-media-selected hidden>
				<br>
				<img
					data-media-selected-img
					alt=""
					style="max-width: 160px; height: auto;">
				<br>
				<small>
					Selected: <span data-media-selected-name></span>
				</small>
				<button type="button" data-media-clear>Clear selection</button>
			</span>

			<br>

			<small>
				Reuse an existing manual thumbnail without copying the file.
				The selection is applied when you press Update. Uploading a
				new cover takes priority over this selection.
			</small>
		</p>
		<?php endif ?>

		<p>
			<label>Item Type</label><br>

			<select
				name="item_type"
				data-item-type>
				<?php foreach ($itemTypes as $value => $label) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedType === $value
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
				<?php foreach ($schemaLabels as $value => $label) : ?>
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
			<label>Status</label><br>

			<?php
			$currentStatus = (string) $item['status'];
			$canPublish    = auth()->user()->can('items.publish');
			$canUnpublish  = auth()->user()->can('items.unpublish');

			// Mirror ItemController::resolveStatus(): offer only the current
			// status and the transitions this user is allowed to make.
			$allowedStatuses = array_filter(
				['draft', 'published', 'archived'],
				static fn (string $status): bool => match ($status) {
					$currentStatus => true,
					'published'    => $canPublish,
					'archived'     => $canUnpublish,
					default        => $currentStatus !== 'published' || $canUnpublish,
				}
			);
			?>

			<select name="status">
				<?php foreach ($allowedStatuses as $status) : ?>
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

		<?php if (! empty($canLock)) : ?>
			<?php
			// old() cannot tell "unchecked" from "absent": use the previous
			// submission only when one exists.
			$lockChecked = old('title') !== null
				? (bool) old('is_locked')
				: ! empty($isLocked);
			?>

			<p>
				<label>
					<input
						type="checkbox"
						name="is_locked"
						value="1"
						<?= $lockChecked ? 'checked' : '' ?>
					>
					Lock item (owners cannot edit the item or its files)
				</label>
			</p>
		<?php endif ?>

		<button type="submit">
			Update
		</button>
	</form>

	<?php if ($canUseLibrary) : ?>
		<?php // Outside the main form: the dialog contains its own search form. ?>
		<dialog data-media-dialog style="width:min(960px, 95vw);">
			<p>
				<strong>Media Library</strong>
				<button type="button" data-media-close style="float:right;">
					Close
				</button>
			</p>

			<div data-media-content></div>
		</dialog>
	<?php endif ?>
</section>

<script>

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

	(function () {
		const dialog = document.querySelector('[data-media-dialog]');
		const openButton = document.querySelector('[data-media-open]');
		const content = document.querySelector('[data-media-content]');
		const field = document.getElementById('library_file_id');
		const selected = document.querySelector('[data-media-selected]');
		const selectedImg = document.querySelector('[data-media-selected-img]');
		const selectedName = document.querySelector('[data-media-selected-name]');
		const clearButton = document.querySelector('[data-media-clear]');
		const closeButton = document.querySelector('[data-media-close]');
		const coverInput = document.getElementById('cover-upload');
		const pickerUrl = <?= json_encode(url_to('dashboard.media.picker')) ?>;

		if (!dialog || !openButton || !content || !field) {
			return;
		}

		function load(url) {
			content.textContent = 'Loading...';

			fetch(url, {
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			})
				.then(function (response) {
					if (!response.ok) {
						throw new Error('HTTP ' + response.status);
					}

					return response.text();
				})
				.then(function (html) {
					content.innerHTML = html;
				})
				.catch(function () {
					content.textContent = 'Unable to load the media library.';
				});
		}

		function select(id, name, src) {
			field.value = id;
			selectedImg.src = src;
			selectedName.textContent = name;
			selected.hidden = false;

			// An uploaded file would take priority on the server.
			if (coverInput) {
				coverInput.value = '';
			}
		}

		function clearSelection() {
			field.value = '';
			selected.hidden = true;
			selectedImg.removeAttribute('src');
			selectedName.textContent = '';
		}

		openButton.addEventListener('click', function () {
			dialog.showModal();
			load(pickerUrl);
		});

		if (closeButton) {
			closeButton.addEventListener('click', function () {
				dialog.close();
			});
		}

		content.addEventListener('click', function (event) {
			const card = event.target.closest('[data-media-id]');

			if (card) {
				select(
					card.dataset.mediaId,
					card.dataset.mediaName,
					card.dataset.mediaSrc
				);
				dialog.close();

				return;
			}

			const link = event.target.closest('a[href]');

			if (link) {
				event.preventDefault();
				load(link.href);
			}
		});

		content.addEventListener('submit', function (event) {
			const form = event.target.closest('[data-media-search]');

			if (!form) {
				return;
			}

			event.preventDefault();

			load(
				form.getAttribute('action') + '?'
				+ new URLSearchParams(new FormData(form)).toString()
			);
		});

		if (clearButton) {
			clearButton.addEventListener('click', clearSelection);
		}

		if (coverInput) {
			coverInput.addEventListener('change', function () {
				if (coverInput.value !== '') {
					clearSelection();
				}
			});
		}
	}());
</script>

<?= $this->endSection() ?>