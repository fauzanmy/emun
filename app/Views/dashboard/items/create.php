<?php

/**
 * app/Views/dashboard/items/create.php
 * 
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<int, string>> $metadataFields
 * @var array<int,string, array<int, string>> $owners
 * @var string $selectedSchema
 */

$selectedSchema = old(
	'metadata_schema',
	$selectedSchema ?? 'general'
);

if (! array_key_exists($selectedSchema, $itemTypes)) {
	$selectedSchema = 'general';
}

$canAssignOwner = auth()->user()->can('items.assign_owner');

$canPublish = auth()->user()->can('items.publish');

$canUnpublish = auth()->user()->can('items.unpublish');

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<p>
		<a href="<?= url_to('dashboard.items.index') ?>">
			&larr; Back to Items
		</a>
	</p>

	<h1>Create Item</h1>

	<form
		action="<?= url_to('dashboard.items.store') ?>"
		method="post" enctype="multipart/form-data">

		<?= csrf_field() ?>

		<p>
			<label>Collection</label><br>

			<select name="collection_id" required>
				<option value="">
					Select Collection
				</option>

				<?php foreach ($collections as $collection): ?>
					<option
						value="<?= esc($collection['id']) ?>"
						<?= (int) old('collection_id') === (int) $collection['id']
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
				value="<?= old('title') ?>"
				required>
		</p>

		<p>
			<label>Description</label><br>

			<textarea
				name="description"
				rows="3"
				maxlength="200"
			><?= old('description') ?></textarea>

			<br>

			<small>
				Short description. Maximum 200 characters.
			</small>
		</p>

		<?php if ($canAssignOwner): ?>

			<?php $selectedOwner = old('owner_id', '') ?>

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
					value="<?= esc(old('creator', '')) ?>"
					data-owner-manual>

				<small>
					Fill this field when the owner does not have an Emun account.
				</small>
			</p>

		<?php endif ?>

		<p>
			<label for="cover">Upload File (Optional)</label><br>

			<input
				type="file"
				name="cover"
				id="cover"
			>

			<small>
				Supported formats include images, PDF, Office documents,
				text files, archives, audio, and video.
				Maximum size: 100 MB.
				Images may generate a thumbnail automatically.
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
							value="<?= old('metadata.' . $field) ?>"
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
				value="<?= old('item_date') ?? date('Y-m-d') ?>">
		</p>

		<p>
			<label>Status</label><br>

			<select name="status">
				<option
					value="draft"
					<?= old('status', 'draft') === 'draft'
						? 'selected'
						: '' ?>>
					Draft
				</option>

				<?php if ($canPublish): ?>
					<option
						value="published"
						<?= old('status') === 'published'
							? 'selected'
							: '' ?>>
						Published
					</option>
				<?php endif ?>

				<?php if ($canUnpublish): ?>
					<option
						value="archived"
						<?= old('status') === 'archived'
							? 'selected'
							: '' ?>>
						Archived
					</option>
				<?php endif ?>
			</select>
		</p>

		<button type="submit">
			Save
		</button>
	</form>
</section>

<script>

	(function () {
		const accountSelect = document.querySelector('[data-owner-account]');
		const manualInput = document.querySelector('[data-owner-manual]');

		if (!accountSelect || !manualInput) {
			return;
		}

		function syncOwnerFields() {
			const hasAccount = accountSelect.value !== '';

			manualInput.disabled = hasAccount;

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