<?php
/**
 * @var array<string, mixed> $item
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h1>Upload File</h1>

	<p>
		Item:
		<strong><?= esc($item['title']) ?></strong>
	</p>

	<form
		action="<?= url_to('dashboard.files.store', $item['id']) ?>"
		method="post"
		enctype="multipart/form-data"
	>
		<?= csrf_field() ?>

		<p>
			<label for="kind">Kind</label>
			<br>

			<select name="kind" id="kind" required>
				<option value="original">Original</option>
				<option value="attachment">Attachment</option>
				<option value="thumbnail">Thumbnail</option>
			</select>
			<br>
			<small id="kind-help"></small>
		</p>

		<p>
			<label for="access">Access</label>
			<br>

			<select name="access" id="access">
				<option value="public">Public</option>
				<option value="authenticated">Logged-in users only</option>
				<option value="private">Private (restricted permission)</option>
			</select>
		</p>

		<p>
			<label for="file">File</label>
			<br>

			<input
				type="file"
				name="file"
				id="file"
				required
			>
		</p>

		<p>
			<label>
				<input
					type="checkbox"
					name="is_primary"
					id="is_primary"
					value="1"
				>
				Primary File
			</label>
			<br>
			<small>A primary image original creates the item's thumbnail automatically.</small>
		</p>

		<script>
			const kindSelect = document.getElementById('kind');
			const primaryCheckbox = document.getElementById('is_primary');
			const accessSelect = document.getElementById('access');

			const kindHelp = document.getElementById('kind-help');
			const helpTexts = {
				original: '',
				attachment: '',
				thumbnail: 'Image (JPEG, PNG or WebP) shown as this item\'s thumbnail. It replaces the current thumbnail and also appears in the Media Gallery.'
			};

			function updatePrimaryAvailability() {
				const isOriginal = kindSelect.value === 'original';
				kindHelp.textContent = helpTexts[kindSelect.value] || '';

				primaryCheckbox.disabled = !isOriginal;

				if (!isOriginal) {
					primaryCheckbox.checked = false;
				}
			}

			kindSelect.addEventListener('change', updatePrimaryAvailability);

			updatePrimaryAvailability();
		</script>

		<button type="submit">
			Upload
		</button>
	</form>

	<p>
		<a href="<?= url_to('dashboard.files.index', $item['id']) ?>">
			Cancel
		</a>
	</p>

</section>

<?= $this->endSection() ?>