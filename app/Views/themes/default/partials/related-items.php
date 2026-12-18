<?php
/**
 * @file app/Views/themes/default/partials/related-items.php
 *
 * Related items shown below an item page.
 *
 * @var array<int, array<string, mixed>> $relatedItems
 */
?>
<?php if (! empty($relatedItems)) : ?>

<section class="related-items space-y-4" aria-labelledby="related-items-heading">

	<h2 id="related-items-heading" class="heading text-xl font-semibold">Related Items</h2>

	<div class="related-item-list grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">

		<?php foreach ($relatedItems as $related) : ?>

			<?php $relatedThumb = site_thumbnail_url($related['thumbnail'] ?? null); ?>

			<article class="related-item card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

				<a
					class="stretched-link"
					href="<?= url_to('emun.items.show', $related['slug'] ?: $related['ulid']) ?>"
					aria-label="<?= esc($related['title'], 'attr') ?>"
				></a>

				<?php if ($relatedThumb !== '') : ?>

					<div class="card-item-thumbnail p-4 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
						<img
							class="w-auto h-40 object-cover rounded-md"
							src="<?= esc($relatedThumb) ?>"
							srcset="<?= esc(site_thumbnail_srcset($related['thumbnail'] ?? null)) ?>"
							sizes="(max-width: 640px) 50vw, 300px"
							alt="<?= esc($related['title']) ?>"
							width="<?= site_thumbnail_dimension($related['thumbnail'] ?? null, 'width') ?>"
							height="<?= site_thumbnail_dimension($related['thumbnail'] ?? null, 'height') ?>"
							loading="lazy"
							decoding="async"
						>
					</div>

				<?php else : ?>

					<div class="card-item-skeleton h-48 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">
						<img src="<?= esc(site_logo_url()) ?>" alt="" class="w-auto h-20 opacity-20" loading="lazy">
					</div>

				<?php endif ?>

				<div class="card-item-content p-4">
					<h3 class="line-clamp-3 leading-tight"><?= esc($related['title']) ?></h3>
				</div>

			</article>

		<?php endforeach ?>

	</div>

</section>

<?php endif ?>
