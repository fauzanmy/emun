<?php
/**
 * @file app/Views/themes/default/section.php
 *
 * Displays items belonging to a collection.
 *
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $items
 *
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

            <div class="collection-item-list grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-7 mt-8">

                <?php foreach ($items as $item) : ?>

                    <article class="collection-item card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

                        <a
                            class="stretched-link"
                            href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>"
                        ></a>

                        <?php if (! empty($item['thumbnail'])) : ?>

                            <div class="card-item-thumbnail p-6 flex items-center overflow-hidden justify-center bg-blaga-100/50 dark:bg-blaga-800/25 rounded-t-2xl">

                                <img
                                    class="w-auto h-48 object-cover"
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
                                    <use href="<?= esc(theme_asset('icons/sprite.svg#' . strtolower($collection['name']))) ?>"></use>
                                </svg>

                            </div>

                        <?php endif ?>

                        <div class="card-item-content space-y-2 p-4">

                            <h2 class="font-semibold line-clamp-2 leading-tight">
                                <?= esc($item['title']) ?>
                            </h2>

                            <?php if (! empty($item['description'])) : ?>
                                <p class="text-sm line-clamp-3">
                                    <?= esc($item['description']) ?>
                                </p>
                            <?php endif ?>

                            <?php if (! empty($item['item_date'])) : ?>
                                <p class="text-sm text-blaga-500">
                                    <?= esc($item['item_date']) ?>
                                </p>
                            <?php endif ?>

                        </div>

                    </article>

                <?php endforeach ?>

            </div>

        <?php else : ?>

            <div class="collection-results max-w-7xl mx-auto py-4">

                <p>No published items available.</p>

            </div>

        <?php endif ?>

    </section>

</main>

<?= $this->endSection() ?>