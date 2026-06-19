<?php

/**
 * @file app/Views/dashboard/files/edit.php
 * 
 * @var array<string,mixed> $file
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
		action="<?= route_to(
			'dashboard.files.update',
			$file['id']
		) ?>"
		method="post"
	>

		<?= csrf_field() ?>

		<p>

			<label for="kind">
				Kind
			</label>

			<br>

			<select
				name="kind"
				id="kind"
			>

				<option
					value="original"
					<?= $file['kind'] === 'original'
						? 'selected'
						: '' ?>
				>
					Original
				</option>

				<option
					value="preview"
					<?= $file['kind'] === 'preview'
						? 'selected'
						: '' ?>
				>
					Preview
				</option>

				<option
					value="thumbnail"
					<?= $file['kind'] === 'thumbnail'
						? 'selected'
						: '' ?>
				>
					Thumbnail
				</option>

				<option
					value="attachment"
					<?= $file['kind'] === 'attachment'
						? 'selected'
						: '' ?>
				>
					Attachment
				</option>

			</select>

		</p>

		<p>

			<label>

				<input
					type="checkbox"
					name="is_primary"
					value="1"
					<?= $file['is_primary']
						? 'checked'
						: '' ?>
				>

				Primary File

			</label>

		</p>

		<button type="submit">
			Save
		</button>

	</form>

	<p>
		<a href="<?= route_to(
			'dashboard.files.index',
			$file['item_id']
		) ?>">
			Cancel
		</a>
	</p>
</section>
<?= $this->endSection() ?>