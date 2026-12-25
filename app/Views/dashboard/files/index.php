<?php

/**
 * @file app/Views/dashboard/files/index.php
 * 
 * @var array<string,mixed> $item
 * @var array<int,array<string,mixed>> $files
 */

helper('number');

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>


	<h1>Files</h1>

	<p>
		Item:
		<strong><?= esc($item['title']) ?></strong>
	</p>

	<p>
		<a href="<?= url_to('dashboard.files.create', $item['id']) ?>">
			Upload File
		</a>
	</p>

	<?php if ($files === []) : ?>

		<p>No files found.</p>

	<?php else : ?>

		<table class="modern-table">

			<thead>
				<tr>
					<th>ID</th>
					<th>Name</th>
					<th>Kind</th>
					<th>Size</th>
					<th>Mime</th>
					<th>Primary</th>
					<th>Action</th>
				</tr>
			</thead>

			<tbody>

				<?php foreach ($files as $file) : ?>

					<tr>

						<td><?= esc($file['id']) ?></td>

						<td>
							<?= esc($file['original_name']) ?>
						</td>

						<td>
							<?= esc($file['kind']) ?>
						</td>

						<td>
							<?= number_to_size((int) $file['file_size']) ?>
						</td>

						<td>
							<?= esc($file['mime_type']) ?>
						</td>

						<td>
							<?= \App\Models\ItemFileModel::isPrimary($file) ? 'Yes' : 'No' ?>
						</td>

						<td class="action-cell">

							<a
								href="<?= url_to(
									'dashboard.files.view',
									$file['id']
								) ?>"
								target="_blank"
							>
								View
							</a>

							<a
								href="<?= url_to(
									'dashboard.files.download',
									$file['id']
								) ?>"
							>
								Download
							</a>

							<?php if ($file['kind'] !== 'thumbnail') : ?>
								<a href="<?= url_to(
									'dashboard.files.edit',
									$file['id']
								) ?>">
									Edit
								</a>
							<?php endif; ?>

							<form
								action="<?= url_to(
									'dashboard.files.delete',
									$file['id']
								) ?>"
								method="post"
								style="display:inline"
							>

								<?= csrf_field() ?>

								<button
									type="submit"
									onclick="return confirm('Delete file?')"
								>
									Delete
								</button>

							</form>

						</td>

					</tr>

				<?php endforeach ?>

			</tbody>

		</table>

	<?php endif ?>

	<p>
		<a href="<?= url_to('dashboard.items.index') ?>">
			Back to Items
		</a>
	</p>
</section>
<?= $this->endSection() ?>