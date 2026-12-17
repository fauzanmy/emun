<?php
/**
 * @file app/Views/themes/default/section.php
 *
 * Displays items belonging to a collection.
 *
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $items
 * @var \CodeIgniter\Pager\Pager $pager
 * @var array<string, mixed> $item
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/page.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<main class="site-main space-y-6">

	<!-- Collection Header -->
	<section class="collection-header space-y-4">

		<div class="back-to-home">
			<a href="<?= url_to('emun.home') ?>">
				&larr; Home
			</a>
		</div>

		<header class="browse-header max-w-7xl mx-auto flex flex-col space-y-2">

			<h1 class="item-title text-2xl font-semibold">
				<?= esc($collection['name']) ?>
			</h1>

			<?php if (! empty($collection['description'])) : ?>
				<p>
					<?= esc($collection['description']) ?>
				</p>
			<?php endif ?>

		</header>

	</section>

	<!-- Collection Items -->
	<section class="collection-items">

		<?php if ($items !== []) : ?>

			<div class="collection-item-list grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-7 my-8">

				<?php foreach ($items as $index => $item) : ?>

					<article class="collection-item card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

						<a
							class="stretched-link"
							href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>"
						></a>

						<?php if (site_thumbnail_url($item['thumbnail'] ?? null) !== '') : ?>

							<div class="card-item-thumbnail p-6 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">

									<img
										class="w-auto h-48 object-cover"
										src="<?= esc(site_thumbnail_url($item['thumbnail'] ?? null)) ?>"
										srcset="<?= esc(site_thumbnail_srcset($item['thumbnail'] ?? null)) ?>"
										sizes="(max-width: 640px) 50vw, 300px"
										alt="<?= esc($item['title']) ?>"
										width="<?= site_thumbnail_dimension($item['thumbnail'] ?? null, 'width') ?>"
										height="<?= site_thumbnail_dimension($item['thumbnail'] ?? null, 'height') ?>"
										loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
										fetchpriority="<?= $index === 0 ? 'high' : 'auto' ?>"
										decoding="async"
									>

							</div>

						<?php else : ?>

							<div class="card-item-skeleton h-60 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
								<img src="<?= esc(site_logo_url()) ?>" alt="<?= esc(setting('Site.siteTitle') ?? 'Emun Repository') ?>" class="w-auto h-24 opacity-20">
							</div>

						<?php endif ?>

						<div class="card-item-content space-y-1.5 p-3">

							<?php if (! empty($item['created_at'])) : ?>
								<p class="text-xs space-y-0.5">
									Added:
									<?= esc(date(
										'M j, Y',
										strtotime($item['created_at'])
									)) ?>
								</p>
							<?php endif ?>

							<h2 class="line-clamp-3 leading-tight">
								<?= esc($item['title']) ?>
							</h2>

							<?php if (! empty($item['description'])) : ?>
								<p class="text-sm line-clamp-3">
									<?= esc($item['description']) ?>
								</p>
							<?php endif ?>

						</div>

					</article>

				<?php endforeach ?>

			</div>

			<?= $pager->links() ?>

		<?php else : ?>

			<div class="collection-results max-w-7xl mx-auto py-4">

				<p>No published items available.</p>

			</div>

		<?php endif ?>

	</section>

</main>

<?= $this->endSection() ?>
