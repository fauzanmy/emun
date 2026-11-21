<?php
/**
 * @file app/Views/theme/default/partials/home/recent-items
 *
 * @var array<int, array<string, mixed>> $recentItems
 */
?>
<section class="section-items space-y-4">

	<h2 class="heading flex items-center space-x-2 text-xl">
		<svg class="size-4" aria-hidden="true">
			<use href="<?= theme_asset('icons/sprite.svg#card') ?>"></use>
		</svg>
		<span>Recent Items</span>
	</h2>

	<?php if ($recentItems === []) : ?>

		<p>No recent items available.</p>

	<?php else : ?>

		<div class="recent-items grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-7">

			<?php foreach ($recentItems as $item) : ?>

				<div class="card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

					<a class="stretched-link" href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>"></a>

					<?php if (! empty($item['thumbnail'])) : ?>

						<div class="card-item-thumbnail p-4 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
							<img
								class="w-auto h-48 object-cover rounded-md"
								src="<?= esc(
									base_url(
										'uploads/thumbnails/item-'
										. (int) $item['id']
										. '-'
										. $item['thumbnail']['stored_name']
									)
								) ?>"
								alt="<?= esc($item['title']) ?>"
								loading="lazy"
							>
						</div>

					<?php else : ?>

						<div class="card-item-skeleton h-60 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
							<svg class="size-32 text-blaga-500/50" aria-hidden="true">
								<use href="<?= esc(theme_asset('icons/sprite.svg#' . strtolower($item['collection_name']))) ?>"></use>
							</svg>
						</div>

					<?php endif ?>

					<div class="card-item-conten space-y-2 p-4">
				
						<h3 class="font-semibold line-clamp-2 leading-tight"><?= esc($item['title']) ?></h3>

						<ul class="text-sm space-y-0.5">						
						
							<?php if (! empty($item['creator'])) : ?>
								<li><?= esc($item['creator']) ?></li>
							<?php endif ?>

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