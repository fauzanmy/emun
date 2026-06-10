<?php
/**
 * @var array<string, mixed> $item
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, string> $metadataProfiles
 * @var array<string, array<int, string>> $profileFields
 * @var string $selectedProfile
 */
$metadata = [];

if (! empty($item['metadata'])) {
	$metadata = json_decode($item['metadata'], true) ?? [];
}

$selectedProfile = old(
	'metadata_profile',
	$selectedProfile ?? ($item['metadata_profile'] ?? 'general')
);

if (! array_key_exists($selectedProfile, $metadataProfiles)) {
	$selectedProfile = 'general';
}
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<p>
		<a href="<?= route_to('dashboard.items.index') ?>">
			&larr; Back to Items
		</a>
	</p>

	<h1>Edit Item</h1>

	<form
		action="<?= route_to('dashboard.items.update', $item['id']) ?>"
		method="post"
	>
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
						<?= (int) old('collection_id', $item['collection_id']) === (int) $collection['id']
							? 'selected'
							: '' ?>
					>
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
				required
			>
		</p>

		<p>
			<label>Creator</label><br>

			<input
				type="text"
				name="creator"
				value="<?= old('creator', $item['creator']) ?>"
			>
		</p>

		<p>
			<label>Metadata Profile</label><br>

			<select
				name="metadata_profile"
				data-metadata-profile
			>
				<?php foreach ($metadataProfiles as $value => $label) : ?>
					<option
						value="<?= esc($value) ?>"
						<?= $selectedProfile === $value
							? 'selected'
							: '' ?>
					>
						<?= esc($label) ?>
					</option>
				<?php endforeach ?>
			</select>
		</p>

		<h3>Metadata</h3>

		<?php foreach ($profileFields as $profile => $fields) : ?>
			<div
				data-metadata-group="<?= esc($profile) ?>"
				<?= $selectedProfile === $profile ? '' : 'hidden' ?>
			>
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
							<?= $selectedProfile === $profile ? '' : 'disabled' ?>
						>
					</p>
				<?php endforeach ?>
			</div>
		<?php endforeach ?>

		<p>
			<label>Item Type</label><br>

			<input
				type="text"
				name="item_type"
				value="<?= old('item_type', $item['item_type']) ?>"
				readonly
			>
		</p>

		<p>
			<label>Item Date</label><br>

			<input
				type="date"
				name="item_date"
				value="<?= old('item_date', $item['item_date']) ?>"
			>
		</p>

		<p>
			<label>Status</label><br>

			<select name="status">
				<?php foreach (['draft', 'published', 'archived'] as $status) : ?>
					<option
						value="<?= esc($status) ?>"
						<?= old('status', $item['status']) === $status
							? 'selected'
							: '' ?>
					>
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
	const profileSelect = document.querySelector('[data-metadata-profile]');
	const groups = document.querySelectorAll('[data-metadata-group]');

	if (!profileSelect || groups.length === 0) {
		return;
	}

	function syncMetadataFields() {
		const activeValues = {};

		groups.forEach(function (group) {
			group.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)')
				.forEach(function (input) {
					activeValues[input.name] = input.value;
				});
		});

		groups.forEach(function (group) {
			const isActive = group.dataset.metadataGroup === profileSelect.value;

			group.hidden = !isActive;

			group.querySelectorAll('input, select, textarea').forEach(function (input) {
				input.disabled = !isActive;

				if (isActive && Object.prototype.hasOwnProperty.call(activeValues, input.name)) {
					input.value = activeValues[input.name];
				}
			});
		});
	}

	profileSelect.addEventListener('change', syncMetadataFields);
	syncMetadataFields();
}());
</script>

<?= $this->endSection() ?>
