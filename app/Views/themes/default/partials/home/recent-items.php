<?php
/**
 * @file app/Views/theme/default/partials/home/recent-items
 *
 * @var array<int, array<string, mixed>> $recentItems
 */
?>
<section class="section-items space-y-4">

	<h2 class="heading flex items-center space-x-2 text-xl">

		<div class="flex items-center justify-center p-2 rounded-xl bg-blawu/10 dark:bg-blaga-800/50">					
			<svg class="size-5" aria-hidden="true">
				<use href="<?= theme_asset('icons/sprite.svg#file') ?>"></use>
			</svg>
		</div>
		<span>Recent Items</span>
	</h2>

	<?php if ($recentItems === []) : ?>

		<p>No recent items available.</p>

	<?php else : ?>

		<div class="recent-items grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-7">

			<?php foreach ($recentItems as $index => $item) : ?>

				<div class="card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

					<a class="stretched-link" href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>"></a>

					<?php if (site_thumbnail_url($item['thumbnail'] ?? null) !== '') : ?>

						<div class="card-item-thumbnail p-4 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
									<img
										class="w-auto h-48 object-cover rounded-md"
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

						<div class="card-item-skeleton h-56 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
							<img src="<?= esc(site_logo_url()) ?>" alt="<?= esc(setting('Site.siteTitle') ?? 'Emun Repository') ?>" class="w-auto h-24 opacity-20">
						</div>

					<?php endif ?>

					<div class="card-item-conten space-y-2 p-4">
				
						<h3 class="line-clamp-3 leading-tight"><?= esc($item['title']) ?></h3>

						<ul class="text-xs space-y-0.5">						

							<li class="text-">
								Collection:
								<a href="<?= url_to(
									'emun.collections.show',
									$item['collection_slug']
								) ?>">
									<?= esc($item['collection_name']) ?>
								</a>
							</li>

							<?php if (! empty($item['created_at'])) : ?>
								<li>
									Added:
									<?= esc(date(
										'M j, Y',
										strtotime($item['created_at'])
									)) ?>
								</li>
							<?php endif ?>

						</ul>

					</div>

				</div>

			<?php endforeach ?>

		</div>

	<?php endif ?>

</section>
