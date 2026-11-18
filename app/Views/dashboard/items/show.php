<?php

/**
 * app/Views/dashboard/items/show.php
 * 
 * @var array<string,mixed> $item
 * @var array<int,array<string,mixed>> $files
 * @var array<string,int|string>|null $counter
 */
$counter = array_merge(
	[
		'view_count'     => 0,
		'download_count' => 0,
		'like_count'     => 0,
	],
	$counter ?? []
);
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<p>
		<a href="<?= url_to('dashboard.items.index') ?>">
			← Back to Items
		</a>
	</p>

	<h1>
		<?= esc($item['title']) ?>
	</h1>

	<table>

		<tr>
			<th>ID</th>
			<td><?= esc($item['id']) ?></td>
		</tr>

		<tr>
			<th>ULID</th>
			<td><?= esc($item['ulid']) ?></td>
		</tr>

		<tr>
			<th>Collection</th>
			<td><?= esc($item['collection_name']) ?></td>
		</tr>

		<tr>
			<th>Creator</th>
			<td><?= esc($item['creator']) ?></td>
		</tr>
		
		<h2>Cover Image</h2>

		<?php if (! empty($coverImage)) : ?>

			<img
				src="<?= esc(
					url_to('dashboard.items.thumbnail', $item['id'])
					. '?v=' . $coverImage['id']
				) ?>"
				alt="<?= esc($item['title']) ?>"
				style="max-width: 320px; height: auto;"
			>

			<p>
				<strong>File:</strong>
				<?= esc($coverImage['original_name']) ?>
			</p>

			<p>
				<strong>Type:</strong>
				<?= ! empty($manualCover)
					? 'Manual Cover'
					: 'Generated Thumbnail' ?>
			</p>

			<p>
				<a href="<?= url_to('dashboard.items.edit', $item['id']) ?>">
					Change Cover
				</a>
			</p>

		<?php else : ?>

			<p>No cover image available.</p>

			<a href="<?= url_to('dashboard.items.edit', $item['id']) ?>">
				Upload Cover
			</a>

		<?php endif ?>

		<tr>
			<th>Metadata Profile</th>
			<td>
				<?= esc(
					$item['metadata_profile']
					?? 'general'
				) ?>
			</td>
		</tr>

		<tr>
			<th>Status</th>
			<td><?= esc($item['status']) ?></td>
		</tr>

		<tr>
			<th>Date</th>
			<td><?= esc($item['item_date']) ?></td>
		</tr>

		<tr>
			<th>Views</th>
			<td><?= esc($counter['view_count']) ?></td>
		</tr>

		<tr>
			<th>Downloads</th>
			<td><?= esc($counter['download_count']) ?></td>
		</tr>

		<tr>
			<th>Likes</th>
			<td><?= esc($counter['like_count']) ?></td>
		</tr>

	</table>


	<?php

$metadata = [];

if (! empty($item['metadata'])) {
    $metadata = json_decode(
        $item['metadata'],
        true
    ) ?? [];
}

?>

<h2>Metadata</h2>

<?php if ($metadata === []) : ?>

    <p>No metadata.</p>

<?php else : ?>

    <table>

        <?php foreach (
            $metadata as $key => $value
        ) : ?>

            <tr>

                <th>
                    <?= esc(
                        ucwords(
                            str_replace(
                                '_',
                                ' ',
                                $key
                            )
                        )
                    ) ?>
                </th>

                <td>
                    <?= esc($value) ?>
                </td>

            </tr>

        <?php endforeach ?>

    </table>

<?php endif ?>

	<p>

		<a href="<?= url_to('dashboard.items.edit', $item['id']) ?>">
			Edit Item
		</a>

		|

		<a href="<?= url_to('dashboard.files.index', $item['id']) ?>">
			Manage Files
		</a>

	</p>

	<h2>Files</h2>

	<?php if ($files === []) : ?>

		<p>No files uploaded.</p>

	<?php else : ?>

		<table class="modern-table">

			<thead>
				<tr>
					<th>Name</th>
					<th>Kind</th>
					<th>Size</th>
					<th>Action</th>
				</tr>
			</thead>

			<tbody>

			<?php foreach ($files as $file) : ?>

				<tr>

					<td>
						<a
							href="<?= url_to(
								'dashboard.files.view',
								$file['id']
							) ?>"
							target="_blank"
						>
							<?= esc($file['original_name']) ?>
						</a>
					</td>

					<td>
						<?= esc($file['kind']) ?>
					</td>

					<td>
						<?= number_format(
							(int) $file['file_size']
						) ?>
						bytes
					</td>

					<td>

						<a
							href="<?= url_to(
								'dashboard.files.view',
								$file['id']
							) ?>"
							target="_blank"
						>
							View
						</a>

						|

						<a
							href="<?= url_to(
								'dashboard.files.download',
								$file['id']
							) ?>"
						>
							Download
						</a>

					</td>

				</tr>

			<?php endforeach ?>

			</tbody>

		</table>

	<?php endif ?>

</section>

<?= $this->endSection() ?>
