<?php
/**
 * app/Views/dashboard/items/create.php
 * 
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<int, string>> $metadataFields
 * @var array<int,string, array<int, string>> $owners
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $itemTypes
 * @var array<string, array<string, mixed>> $schemas
 * @var array<string, string> $metadataForms
 * @var array<int, array<string, mixed>> $owners
 * @var string $selectedSchema
 * @var array<int, array<string, mixed>> $tags
 */

$selectedType = old('item_type', 'document');

if (! array_key_exists($selectedType, $itemTypes)) {
    $selectedType = 'document';
}

$canAssignOwner = auth()->user()->can('items.assign_owner');

$canPublish = auth()->user()->can('items.publish');

$canUnpublish = auth()->user()->can('items.unpublish');

$canAssignTags = auth()->user()->can('tags.assign');

$selectedTags = old('tags', []);
$selectedTags = is_array($selectedTags) ? $selectedTags : [];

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
			<label for="slug">Slug</label><br>

			<input
				type="text"
				id="slug"
				name="slug"
				value="<?= esc(old('slug') ?? '') ?>"
				maxlength="200"
				placeholder="Leave empty to create it from the title">

			<br>

			<small>
				Used in the public URL. It stays the same when you later edit the title.
			</small>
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

		<?php if ($canAssignTags): ?>

			<p>
				<label for="tags">Tags</label><br>

				<select
					name="tags[]"
					id="tags"
					multiple
					size="5">

					<?php foreach ($tags as $tag): ?>
						<option
							value="<?= esc($tag['id']) ?>"
							<?= in_array(
								(string) $tag['id'],
								array_map('strval', $selectedTags),
								true
							) ? 'selected' : '' ?>>
							<?= esc($tag['name']) ?>
						</option>
					<?php endforeach ?>

				</select>

				<br>

				<small>
					Hold Ctrl (Windows/Linux) or Command (macOS)
					to select multiple tags.
				</small>
			</p>

		<?php endif ?>

		<?php if ($canAssignOwner): ?>

			<?php $selectedOwner = old('owner_id', auth()->id()) ?>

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
				<?php foreach ($schemas as $value => $schema) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedSchema === $value
							? 'selected'
							: '' ?>>
						<?= esc($schema['label'] ?? $value) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<h3>Metadata</h3>

		<?php foreach ($metadataForms as $schemaKey => $formHtml) : ?>
			<div
				data-metadata-group="<?= esc($schemaKey) ?>"
				<?= $selectedSchema === $schemaKey ? '' : 'hidden' ?>>

				<?= $formHtml ?>

			</div>
		<?php endforeach ?>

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
</script>

<?= $this->endSection() ?>