<?php
/**
 * @var array<string, mixed> $file
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h1>Edit File</h1>

	<p>
		<strong><?= esc($file['original_name']) ?></strong>
	</p>

	<p>
		<?= esc($file['mime_type']) ?>
	</p>

	<form
		action="<?= url_to('dashboard.files.update', $file['id']) ?>"
		method="post"
	>
		<?= csrf_field() ?>

		<p>
			<label for="kind">Kind</label>
			<br>

			<select name="kind" id="kind" required>
				<option
					value="original"
					<?= $file['kind'] === 'original' ? 'selected' : '' ?>
				>
					Original
				</option>

				<option
					value="thumbnail"
					<?= $file['kind'] === 'thumbnail' ? 'selected' : '' ?>
				>
					Thumbnail
				</option>

				<option
					value="attachment"
					<?= $file['kind'] === 'attachment' ? 'selected' : '' ?>
				>
					Attachment
				</option>
			</select>
		</p>

		<p>
			<label for="access">Access</label>
			<br>

			<?php $currentAccess = (string) ($file['access'] ?? 'public') ?>

			<select name="access" id="access">
				<option value="public" <?= $currentAccess === 'public' ? 'selected' : '' ?>>
					Public
				</option>
				<option value="authenticated" <?= $currentAccess === 'authenticated' ? 'selected' : '' ?>>
					Logged-in users only
				</option>
				<option value="private" <?= $currentAccess === 'private' ? 'selected' : '' ?>>
					Private (restricted permission)
				</option>
			</select>
		</p>

		<p>
			<label>
				<input
					type="checkbox"
					name="is_primary"
					id="is_primary"
					value="1"
					<?= ! empty($file['is_primary']) ? 'checked' : '' ?>
				>
				Primary File
			</label>
		</p>

		<script>
			const kindSelect = document.getElementById('kind');
			const primaryCheckbox = document.getElementById('is_primary');
			const accessSelect = document.getElementById('access');

			function updatePrimaryAvailability() {
				const isOriginal = kindSelect.value === 'original';

				// Thumbnails are decorative and have no access policy.
				accessSelect.disabled = kindSelect.value === 'thumbnail';

				primaryCheckbox.disabled = !isOriginal;

				if (!isOriginal) {
					primaryCheckbox.checked = false;
				}
			}

			kindSelect.addEventListener('change', updatePrimaryAvailability);

			updatePrimaryAvailability();
		</script>

		<button type="submit">
			Save
		</button>
	</form>

	<p>
		<a href="<?= url_to('dashboard.files.index', $file['item_id']) ?>">
			Cancel
		</a>
	</p>

</section>

<?= $this->endSection() ?>