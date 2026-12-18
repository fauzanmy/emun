
<?php
/**
 * @file app/Views/themes/default/search.php
 *
 * @var string $keyword
 * @var int $collectionId
 * @var string $sort
 *
 * @var array<int, array<string, mixed>> $collections
 * @var array<int, array<string, mixed>> $items
 *
 * @var \CodeIgniter\Pager\Pager $pager
 *
 * @var array<string, mixed> $collection
 * @var array<string, mixed> $item
 */

$keyword      = $keyword ?? '';
$collectionId = $collectionId ?? 0;
$sort         = $sort ?? '';
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/page.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<main id="main-content" tabindex="-1" class="site-main space-y-6">

	<div class="back-to-home">
		<a href="<?= url_to('emun.home') ?>">&larr; Collections</a>
	</div>
	
	<section class="search-items">

		<header class="browse-header max-w-7xl mx-auto flex flex-col space-y-4">

			<h1 class="item-title text-2xl font-semibold">
				Search Page
			</h1>


		<!-- Search Form -->
		<form
			class="rounded-3xl border border-blaga-200 bg-white p-3 shadow-sm dark:border-blaga-700 dark:bg-blaga-800/25"
			method="get"
			action="<?= url_to('emun.search') ?>"
		>
			<!-- Search Input -->
			<div class="flex items-center gap-2 rounded-2xl border border-blaga-200 bg-blaga-50 px-3 focus-within:border-blawu/69 focus-within:ring-2 focus-within:ring-blawu/20 dark:border-blaga-700 dark:bg-blaga-800/25">

				<svg
					class="size-5 shrink-0 text-blaga-400"
					xmlns="http://www.w3.org/2000/svg"
					viewBox="0 0 24 24"
					fill="none"
					stroke="currentColor"
					stroke-width="2"
					stroke-linecap="round"
					stroke-linejoin="round"
					aria-hidden="true"
				>
					<circle cx="11" cy="11" r="8"/>
					<path d="m21 21-4.35-4.35"/>
				</svg>

				<input
					aria-label="Search keywords"
					class="w-full border-0 bg-transparent px-1 py-3 text-sm text-blaga-900 outline-none placeholder:text-blaga-500 focus:ring-0 dark:text-white dark:placeholder:text-blaga-400"
					type="search"
					name="q"
					value="<?= esc($keyword) ?>"
					placeholder="Search documents, files, and resources..."
				>

				<?php if ($keyword !== '' || $collectionId || $sort !== '') : ?>
					<a
						class="shrink-0 rounded-lg px-2 py-1.5 text-xs font-medium text-blaga-600 transition hover:bg-blaga-200 dark:text-blaga-300 hover:text-blaga-900 dark:hover:bg-blaga-700 dark:hover:text-white"
						href="<?= url_to('emun.search') ?>"
					>
						Reset
					</a>
				<?php endif ?>

			</div>

			<!-- Filters -->
			<div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center">

				<!-- Collection -->
				<div class="flex-1">
					<label
						for="search-collection"
						class="mb-1.5 block text-xs font-medium text-blaga-600 dark:text-blaga-400"
					>
						Collection
					</label>

					<select
						id="search-collection"
						name="collection"
						class="block w-full rounded-2xl border border-blaga-200 bg-white px-3 py-2.5 text-sm text-blaga-700 outline-none focus:border-blawu/69 focus:ring-2 focus:ring-blawu/20 dark:border-blaga-700 dark:bg-blaga-800/20 dark:text-blaga-400"
					>
						<option value="">All Collections</option>

						<?php foreach ($collections as $collection) : ?>
							<option
								value="<?= (int) $collection['id'] ?>"
								<?= (int) $collectionId === (int) $collection['id'] ? 'selected' : '' ?>
							>
								<?= esc($collection['name']) ?>
							</option>
						<?php endforeach ?>
					</select>
				</div>

				<!-- Sort -->
				<div class="flex-1">
					<label
						for="search-sort"
						class="mb-1.5 block text-xs font-medium text-blaga-600 dark:text-blaga-400"
					>
						Sort By
					</label>

					<select
						id="search-sort"
						name="sort"
						class="block w-full rounded-2xl border border-blaga-200 bg-white px-3 py-2.5 text-sm text-blaga-700 outline-none focus:border-blawu/69 focus:ring-2 focus:ring-blawu/20 dark:border-blaga-700 dark:bg-blaga-800/20 dark:text-blaga-400"
					>
						<option value="" <?= $sort === '' ? 'selected' : '' ?>>
							Newest First
						</option>

						<option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>
							Oldest First
						</option>

						<option value="title_asc" <?= $sort === 'title_asc' ? 'selected' : '' ?>>
							Title A-Z
						</option>

						<option value="title_desc" <?= $sort === 'title_desc' ? 'selected' : '' ?>>
							Title Z-A
						</option>

						<option value="views" <?= $sort === 'views' ? 'selected' : '' ?>>
							Most Viewed
						</option>

						<option value="downloads" <?= $sort === 'downloads' ? 'selected' : '' ?>>
							Most Downloaded
						</option>
					</select>
				</div>

				<!-- Submit -->
				<div class="sm:self-end">
					<button
						type="submit"
						class="flex w-full items-center justify-center gap-2 rounded-full bg-blue-600 px-6 py-2.5 text-sm font-medium text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-blaga-900 sm:w-auto"
					>
						<svg
							class="size-4"
							xmlns="http://www.w3.org/2000/svg"
							viewBox="0 0 24 24"
							fill="none"
							stroke="currentColor"
							stroke-width="2"
							stroke-linecap="round"
							stroke-linejoin="round"
							aria-hidden="true"
						>
							<circle cx="11" cy="11" r="8"/>
							<path d="m21 21-4.35-4.35"/>
						</svg>

						Search
					</button>
				</div>

			</div>
		</form>

		</header>

	</section>

	<!-- Search Results -->
	<section class="search-results">

		<div class="max-w-7xl mx-auto">
			<?php if ($keyword !== '') : ?>
				<h2 class="text-xl">Search results for: <span><?= esc($keyword) ?></span></h2>
			<?php else : ?>
				<h2 class="sr-only">Results</h2>
			<?php endif ?>
		</div>

		<?php if ($items !== []) : ?>

			<div class="max-w-7xl mx-auto mt-2">
				<p>Showing <?= count($items) ?> item(s).</p>
			</div>

			<div class="search-result-items grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-7 my-8">

				<?php foreach ($items as $index => $item) : ?>

					<div class="search-result card-item flex flex-col rounded-2xl group relative bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">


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
								<img src="<?= esc(site_logo_url()) ?>" alt="" class="w-auto h-24 opacity-20">
							</div>

						<?php endif ?>

						<div class="card-item-conten space-y-2 p-4">

							<h3 class="font-semibold line-clamp-2 leading-tight"><a class="stretched-link link-plain" href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>"><?= esc($item['title']) ?></a></h3>

							<ul class="text-sm">

								<?php if (! empty($item['collection_name'])) : ?>
									<li>
										<span>Collection:</span>
										<?= esc($item['collection_name']) ?>
									</li>
								<?php endif ?>

								<?php if (isset($item['view_count'])) : ?>
									<li>
										<span>Views:</span>
										<?= (int) $item['view_count'] ?>
									</li>
								<?php endif ?>

								<?php if (isset($item['download_count'])) : ?>
									<li>
										<span>Downloads:</span>
										<?= (int) $item['download_count'] ?>
									</li>
								<?php endif ?>

							</ul>
						
						</div>

					</div>

				<?php endforeach ?>

			</div>

			<!-- Pagination -->
			<?= $pager->links() ?>

		<?php else : ?>

			<div class="search-results max-w-7xl mx-auto py-4">
				
				<p>No items found.</p>

			</div>


		<?php endif ?>

	</section>


</main>

<?= $this->endSection() ?>
