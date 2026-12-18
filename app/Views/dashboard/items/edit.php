<?php

/**
 * @file app/Views/dashboard/items/edit.php
 *
 * @var array<string, mixed> $item
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<string, mixed>> $schemas
 * @var array<string, string> $metadataForms
 * @var bool $schemaUnavailable
 * @var array<int, array<string, mixed>> $tags
 * @var array<int, array<string, mixed>> $canAssignTags
 * @var bool $canUseLibrary
 * @var array<string, mixed>|null $thumbnail
 * @var array<int, array<string, mixed>> $owners
 * @var string $selectedSchema
 */

$selectedType = old(
    'item_type',
    $item['item_type'] ?? 'document'
);

if (! array_key_exists($selectedType, $itemTypes)) {
    $selectedType = 'document';
}

if (! array_key_exists($selectedType, $itemTypes)) {
	$selectedType = 'document';
}

$canAssignOwner = auth()->user()->can('items.assign_owner');

// old() cannot tell "nothing selected" from "absent": use the previous
// submission only when one exists.
$selectedTags = old('title') !== null
    ? (old('tags') ?? [])
    : ($selectedTags ?? []);
$selectedTags = is_array($selectedTags) ? $selectedTags : [];

$selectedTagIds = array_map('strval', $selectedTags);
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
			<label for="slug">Slug</label><br>

			<input
				type="text"
				id="slug"
				name="slug"
				value="<?= esc(old('slug', $item['slug'] ?? '')) ?>"
				maxlength="200">

			<br>

			<small>
				Public URL:
				<code><?= ($item['slug'] ?? '') !== ''
					? esc(url_to('emun.items.show', $item['slug']))
					: '&mdash;' ?></code><br>
				Changing the title does not change the slug. Edit this field to
				change the URL, or clear it to rebuild it from the title.
				Old links stop working once the slug changes.
			</small>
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

		<?php if ($canAssignTags): ?>
			<p>
				<label for="tags">Tags</label><br>

				<select name="tags[]" id="tags" multiple size="5">
					<?php foreach ($tags as $tag): ?>
						<option
							value="<?= esc($tag['id']) ?>"
							<?= in_array(
								(string) $tag['id'],
								$selectedTagIds,
								true
							) ? 'selected' : '' ?>>
							<?= esc($tag['name']) ?>
						</option>
					<?php endforeach ?>
				</select>

				<br>

				<small>
					Hold Ctrl (Windows/Linux) or Command (macOS) to select multiple tags.
				</small>
			</p>
		<?php endif ?>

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
			<label>Thumbnail</label><br>

			<?php if (! empty($thumbnail)) : ?>

				<img
					src="<?= esc($thumbnail['url']) ?>"
					alt="<?= esc($item['title']) ?>"
					style="max-width: 240px; height: auto;"
				>

				<br>

				<small>
					<?= esc($thumbnail['name']) ?>
					&middot; <?= esc(ucfirst($thumbnail['access'])) ?>
				</small>

				<br>

				<label>
					<input
						type="checkbox"
						name="remove_cover"
						value="1"
					>
					Remove Thumbnail
				</label>

				<br>

				<small>
					<?php if ((int) $thumbnail['usage_count'] > 1) : ?>
						Also used by <?= (int) $thumbnail['usage_count'] - 1 ?>
						other item(s). Removing it here keeps it for them.
					<?php else : ?>
						No other item uses this thumbnail. Removing it deletes
						its files from storage.
					<?php endif ?>
					<?php if ($thumbnail['source'] !== 'manual') : ?>
						Generated automatically from the original image.
					<?php endif ?>
				</small>

			<?php else : ?>

				<p>No thumbnail.</p>

			<?php endif ?>

			<br>

			<label for="cover-upload">
				<?= ! empty($thumbnail)
					? 'Change Thumbnail'
					: 'Upload Thumbnail' ?>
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
				Upload a new image to replace the current thumbnail.
			</small>
		</p>

				<?php if ($canUseLibrary) : ?>
		<p>
			<button type="button" data-media-open>
				Choose from Media Gallery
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
				Reuse an existing thumbnail without copying any file.
				The selection is applied when you press Update. Uploading a
				new thumbnail takes priority over this selection.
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
				data-item-schema
				required>

				<?php if ($schemaUnavailable) : ?>
					<option
						value="<?= esc($selectedSchema) ?>"
						selected>
						Unavailable schema (<?= esc($selectedSchema) ?>)
					</option>
				<?php endif ?>

				<?php foreach ($schemas as $value => $schema) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedSchema === $value
							? 'selected'
							: '' ?>>

						<?= esc($schema['label'] ?? $value) ?>

						<?= empty($schema['active']) ? ' (inactive)' : '' ?>
					</option>
				<?php endforeach ?>
			</select>

			<?php if ($schemaUnavailable) : ?>
				<br>
				<small>
					The current metadata schema is unavailable.
					Select an active schema before saving this item.
				</small>
			<?php endif ?>
		</p>

		<h3>Metadata</h3>

		<?php foreach ($metadataForms as $schemaKey => $formHtml) : ?>
			<div
				data-metadata-group="<?= esc($schemaKey) ?>"
				<?= $selectedSchema === $schemaKey ? '' : 'hidden' ?>>

				<?= $formHtml ?>

			</div>
		<?php endforeach ?>

		<?php if ($schemaUnavailable) : ?>
			<p>
				<em>
					Metadata fields cannot be rendered because the current schema
					is unavailable.
				</em>
			</p>
		<?php endif ?>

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
				<strong>Media Gallery</strong>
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
		const schemaSelect = document.querySelector('[data-item-schema]');
		const groups = document.querySelectorAll('[data-metadata-group]');

		if (!schemaSelect || groups.length === 0) {
			return;
		}

		function syncMetadataFields() {
			groups.forEach(function(group) {
				const isActive = group.dataset.metadataGroup === schemaSelect.value;

				group.hidden = !isActive;

				group.querySelectorAll('input, select, textarea').forEach(function(input) {
					input.disabled = !isActive;
				});
			});
		}

		schemaSelect.addEventListener('change', syncMetadataFields);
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
					content.textContent = 'Unable to load the Media Gallery.';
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