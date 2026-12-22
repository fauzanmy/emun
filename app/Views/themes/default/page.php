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
 * @var bool|null $liked Signed-in user's like state; null for guests (kept in the browser)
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

						<div class="description-list-item flex items-center">
							<dt class="w-32 font-bold">Likes</dt>
							<dd class="flex items-center gap-3">
								<span data-item-likes aria-live="polite"><?= number_format((int) ($counter['like_count'] ?? 0)) ?></span>
								<button
									type="button"
									class="group inline-flex items-center gap-1.5 rounded-full border border-blaga-500/40 px-3 py-1 text-sm
										hover:bg-blaga-100 dark:hover:bg-blaga-800
										aria-pressed:border-primary aria-pressed:text-primary
										dark:aria-pressed:border-secondary dark:aria-pressed:text-secondary
										disabled:opacity-60"
									aria-pressed="<?= $liked === true ? 'true' : 'false' ?>"
									data-like-button
									data-like-url="<?= esc(url_to('emun.items.like', (int) $item['id'])) ?>"
									data-unlike-url="<?= esc(url_to('emun.items.unlike', (int) $item['id'])) ?>"
									<?= $liked === null ? 'data-like-guest' : '' ?>
								>
									<svg class="size-4 fill-none group-aria-pressed:fill-current" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
										<path stroke-linejoin="round" d="M12 21s-7.5-4.6-9.6-9.3C.9 8.2 3.1 4 7 4c2.1 0 3.6 1.1 5 2.9C13.4 5.1 14.9 4 17 4c3.9 0 6.1 4.2 4.6 7.7C19.5 16.4 12 21 12 21z"/>
									</svg>
									Like<span class="sr-only"> this item</span>
								</button>
							</dd>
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

<?php /* Counters: this page may be cached, so its view and like counts can be stale. On every load,
	fetch the current counts: counting a view once per browser per day, otherwise only reading them. */ ?>
<script>
(() => {
	const key = 'emun:viewed:<?= (int) $item['id'] ?>';
	const day = 864e5;

	let countView = true;

	try {
		countView = Date.now() - Number(localStorage.getItem(key)) >= day;
	} catch (e) {}

	const request = countView
		? fetch(<?= json_encode(url_to('emun.items.view', (int) $item['id']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
			method: 'POST',
			keepalive: true,
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
		})
		: fetch(<?= json_encode(url_to('emun.items.counts', (int) $item['id']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, {
			credentials: 'same-origin',
			cache: 'no-store',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
		});

	request
		.then((response) => (response.ok ? response.json() : null))
		.then((data) => {
			if (! data) return;

			if (countView) {
				try { localStorage.setItem(key, String(Date.now())); } catch (e) {}
			}

			const views = document.querySelector('[data-item-views]');
			const likes = document.querySelector('[data-item-likes]');
			const button = document.querySelector('[data-like-button]');

			if (views) views.textContent = Number(data.views).toLocaleString('en-US');

			// Skip while a like click is in flight: its own answer is newer.
			if (likes && ! (button && button.disabled)) {
				likes.textContent = Number(data.likes).toLocaleString('en-US');
			}
		})
		.catch(() => {});
})();
</script>
<?php /* Like button: signed-in likes are stored per user; guest likes only move the counter and are remembered in this browser. */ ?>
<script>
(() => {
	const button = document.querySelector('[data-like-button]');

	if (! button) return;

	const key = 'emun:liked:<?= (int) $item['id'] ?>';
	const guest = 'likeGuest' in button.dataset;
	const count = document.querySelector('[data-item-likes]');

	const remembered = () => {
		try { return localStorage.getItem(key) === '1'; } catch (e) { return false; }
	};

	const remember = (liked) => {
		try {
			if (liked) localStorage.setItem(key, '1');
			else localStorage.removeItem(key);
		} catch (e) {}
	};

	if (guest) button.setAttribute('aria-pressed', remembered() ? 'true' : 'false');

	button.addEventListener('click', () => {
		const like = button.getAttribute('aria-pressed') !== 'true';

		button.disabled = true;

		fetch(like ? button.dataset.likeUrl : button.dataset.unlikeUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
		})
			.then((response) => (response.ok ? response.json() : null))
			.then((data) => {
				if (! data) return;

				button.setAttribute('aria-pressed', data.liked ? 'true' : 'false');

				if (guest) remember(data.liked);
				if (count) count.textContent = Number(data.likes).toLocaleString('en-US');
			})
			.catch(() => {})
			.finally(() => { button.disabled = false; });
	});
})();
</script>
<?= $this->endSection() ?>
