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
 * @var array<int, array<string, mixed>> $relatedItems
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/page.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>


<?php
	$thumbnailSrc = site_thumbnail_url($thumbnail ?? null, 'large');
?>

<main id="main-content" tabindex="-1" class="site-main">
	
	<div class=" max-w-7xl mx-auto space-y-8">

		<nav class="breadcrumb mb-6" aria-label="Breadcrumb">

			<ol class="flex items-center gap-2 text-sm overflow-hidden">
				<li class="flex items-center gap-2">
					<a href="<?= url_to('emun.home') ?>">Home</a>
					<span class="separator text-blaga-600 dark:text-blaga-400" aria-hidden="true">/</span>
				</li>
				<li class="flex items-center gap-2">
					<a href="<?= url_to('emun.collections.show',$collection['slug']) ?>"><?= esc($collection['name']) ?></a>
					<span class="separator text-blaga-600 dark:text-blaga-400" aria-hidden="true">/</span>
				</li>
				<li class="flex items-center gap-2 min-w-0"><span class="block truncate text-blaga-600 dark:text-blaga-400" aria-current="page"><?= esc($item['title']) ?></span></li>
			</ol>

		</nav>

		<div class="page-item">

			<!-- Thumbnail -->
			<section class="item-preview" aria-label="Preview item">
				<div class="item-preview-frame flex items-center justify-center min-h-64 p-4
							rounded-2xl border border-blaga-500/25 bg-blaga-50 dark:bg-blaga-950"
					data-item-type="">

					<?php if ($thumbnailSrc !== '') : ?>

						<figure>
									<img
										class="block w-auto h-auto max-w-full max-h-[70vh] object-contain"
										src="<?= esc($thumbnailSrc) ?>"
										srcset="<?= esc(site_thumbnail_srcset($thumbnail)) ?>"
										sizes="(max-width: 768px) 100vw, 720px"
										alt="<?= esc($item['title']) ?>"
										width="<?= site_thumbnail_dimension($thumbnail, 'width', 'large') ?>"
										height="<?= site_thumbnail_dimension($thumbnail, 'height', 'large') ?>"
										fetchpriority="high"
										decoding="async"
									>
						</figure>

					<?php else : ?>

						<div class="item-preview-placeholder flex items-center justify-center flex-col text-center">
							<img src="<?= esc(site_logo_url()) ?>" alt="" class="w-auto h-24 opacity-20 dark:opacity-33">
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
						
						<?php if (emun_logged_in()) : ?>
						<div class="description-list-item flex">
							<dt class="w-32 font-bold">ULID</dt>
							<dd><?= esc($item['ulid']) ?></dd>
						</div>
						<?php endif ?>
						<div class="description-list-item flex">
							<dt class=" w-32 font-bold">Views</dt>
							<dd data-item-views><?= number_format((int) ($counter['view_count'] ?? 0)) ?></dd>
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
									Download<span class="sr-only"> <?= esc($file['original_name']) ?></span>
								</a>
							<?php elseif ($state === 'login') : ?>
								<a class="btn hover:text-primary" href="<?= url_to('emun.download', $file['id']) ?>">
									Log in to download<span class="sr-only"> <?= esc($file['original_name']) ?></span>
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

		<?= $this->include(theme_view('partials/related-items')) ?>
	</div>
</main>

<?php /* View counter beacon: counts once per browser per day, works on cached pages. */ ?>
<script>
(() => {
	const key = 'emun:viewed:<?= (int) $item['id'] ?>';
	const day = 864e5;

	try {
		if (Date.now() - Number(localStorage.getItem(key)) < day) return;
	} catch (e) {}

	fetch(<?= json_encode(url_to('emun.items.view', (int) $item['id']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
		method: 'POST',
		keepalive: true,
		credentials: 'same-origin',
		headers: { 'X-Requested-With': 'XMLHttpRequest' },
	})
		.then((response) => (response.ok ? response.json() : null))
		.then((data) => {
			if (! data) return;

			try { localStorage.setItem(key, String(Date.now())); } catch (e) {}

			const views = document.querySelector('[data-item-views]');

			if (views) views.textContent = Number(data.views).toLocaleString('en-US');
		})
		.catch(() => {});
})();
</script>
<?= $this->endSection() ?>
