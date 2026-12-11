<?php
/**
 * @file app/Views/theme/default/page.php
 *
 * Displays the detail page for a single post item
 *
 * @var array<string, mixed> $item
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $files
 * @var array<string, mixed>|null $thumbnail
 * @var array<string, mixed> $counter
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/page.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>


<?php
	$thumbnailMetadata = [];

	if ($thumbnail !== null) {
		$thumbnailMetadata = \App\Models\ItemFileModel::decodeMetadata(
			$thumbnail['metadata'] ?? null
		);
	}

	$thumbnailWidth = (int) ($thumbnailMetadata['width'] ?? 0);
	$thumbnailHeight = (int) ($thumbnailMetadata['height'] ?? 0);
?>

<main class="site-main">
	
	<div class=" max-w-7xl mx-auto space-y-8">

		<section class="breadcrumb mb-6" aria-label="Breadcrumb">

			<ul class="flex items-center gap-2 text-sm overflow-hidden">
				<li class="flex items-center gap-2">
					<a href="<?= url_to('emun.home') ?>">Home</a>
					<span class="separator text-gray-400" aria-hidden="true">/</span>
				</li>
				<li class="flex items-center gap-2">
					<a href="<?= url_to('emun.collections.show',$collection['slug']) ?>"><?= esc($collection['name']) ?></a>
					<span class="separator text-gray-400" aria-hidden="true">/</span>
				</li>
				<li class="flex items-center gap-2"><span class="block truncate text-blaga-500" aria-current="page"><?= esc($item['title']) ?></span></li>
			</ul>

		</section>

		<div class="page-item">

			<!-- Thumbnail -->
			<section class="item-preview" aria-label="Preview item">
				<div class="item-preview-frame flex items-center justify-center min-h-64 p-4
							rounded-2xl border border-blaga-500/25 bg-blaga-50 dark:bg-blaga-950"
					data-item-type="">

					<?php if ($thumbnail !== null) : ?>

						<figure>
									<img
										class="block w-auto h-auto max-w-full max-h-[70vh] object-contain"
										src="<?= esc(site_thumbnail_url((int) $item['id'], $thumbnail)) ?>"
										srcset="<?= esc(site_thumbnail_srcset((int) $item['id'], $thumbnail)) ?>"
										sizes="(max-width: 768px) 100vw, 720px"
										alt="<?= esc($item['title']) ?>"
										width="<?= $thumbnailWidth > 0 ? $thumbnailWidth : '' ?>"
										height="<?= $thumbnailHeight > 0 ? $thumbnailHeight : '' ?>"
										fetchpriority="high"
										decoding="async"
									>
						</figure>

					<?php else : ?>

						<div class="item-preview-placeholder flex items-center justify-center flex-col text-center" role="img" aria-label="Preview not available">
							<img src="<?= esc(site_logo_url()) ?>" alt="<?= esc(setting('Site.siteTitle') ?? 'Emun Repository') ?>" class="w-auto h-24 opacity-20 dark:opacity-33">
							<p class="mt-2 text-sm">Preview not available</p>
						</div>

					<?php endif ?>

				</div>
			</section>

			<!-- Details -->
			<div class="item-details space-y-6">

				<h1 class="item-title text-xl font-semibold"><?= esc($item['title']) ?></h1>

				<?php if (! empty($item['description'])) : ?>
					<p class="description"><?= esc($item['description']) ?></p>
				<?php endif ?>

				<?php if (! empty($tags)) : ?>
					<div class="item-tags">
						<h2 class="text-sm font-semibold mb-2">Tags</h2>

						<ul class="flex flex-wrap gap-2">
							<?php foreach ($tags as $tag) : ?>
								<li>
									<a
										href="<?= url_to('emun.tags.show', $tag['slug']) ?>"
										class="inline-block rounded-full border px-3 py-1 text-sm hover:bg-blaga-100 dark:hover:bg-blaga-800"
									>
										<?= esc($tag['name']) ?>
									</a>
								</li>
							<?php endforeach ?>
						</ul>
					</div>
				<?php endif ?>

				<!-- Description -->
				<div class="description-lists">
				
					<dl class="description-list flex flex-col space-y-2">

						<div class="description-list-item flex">
							<dt class="w-32 font-bold">Collection</dt>
							<dd><?= esc($collection['name']) ?></dd>
						</div>

						<div class="description-list-item flex">
							<dt class="w-32 font-bold">Type</dt>
							<dd><?= esc(ucwords(str_replace('_', ' ', $item['item_type']))) ?></dd>
						</div>
						
						<?php if (auth()->loggedIn()) : ?>
						<div class="description-list-item flex">
							<dt class="w-32 font-bold">ULID</dt>
							<dd><?= esc($item['ulid']) ?></dd>
						</div>
						<?php endif ?>
						<div class="description-list-item flex">
							<dt class=" w-32 font-bold">Views</dt>
							<dd><?= number_format((int) ($counter['view_count'] ?? 0)) ?></dd>
						</div>

					</dl>

				</div>

				<!-- Files -->
				<div class="files">

					<h2 class="item-subtitle text-xl font-semibold mb-2">Files</h2>

					<?php if ($files === []) : ?>

						<p>No files available.</p>

					<?php else : ?>

						<?php foreach ($files as $file) : ?>

							<p>
								<?= esc($file['original_name']) ?>

								<?php if (! empty($file['file_size'])) : ?>
									<span class="text-sm">(<?= number_format((int) $file['file_size']) ?> bytes)</span>
								<?php endif ?>
							</p>

							<?php $state = $file['access_state'] ?? 'allow'; ?>

							<?php if ($state === 'allow') : ?>
								<a class="btn hover:text-primary" href="<?= url_to('emun.download', $file['id']) ?>">
									Download
								</a>
							<?php elseif ($state === 'login') : ?>
								<a class="btn hover:text-primary" href="<?= url_to('emun.download', $file['id']) ?>">
									Log in to download
								</a>
							<?php else : ?>
								<span class="text-sm">Restricted</span>
							<?php endif ?>

						<?php endforeach ?>

					<?php endif ?>

				</div>

			<!-- Metadata -->
			<div class="item-metadata description">

				<?php $metadataFields = item_metadata($item); ?>

				<?php if ($metadataFields !== []) : ?>

					<h2 class="description-title text-xl font-semibold mb-2">
						Metadata
					</h2>

					<dl class="description-list">

						<?php foreach ($metadataFields as $field) : ?>

							<?php
								$fieldClasses = implode(
									' ',
									metadata_value_classes($field['value'])
								);
							?>

							<div class="description-list-item<?= $fieldClasses !== '' ? ' ' . esc($fieldClasses) : '' ?>">

								<dt class="description-term">
									<?= esc($field['label']) ?>
								</dt>

								<dd class="description-value">
									<?= metadata_value_html($field['value']) ?>
								</dd>

							</div>

						<?php endforeach ?>

					</dl>

				<?php endif ?>

			</div>

			</div>
		</div>
	</div>
</main>
<?= $this->endSection() ?>
