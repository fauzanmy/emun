<?php
/**
 * @file app/Views/theme/default/home.php
 *
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $recentItems
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/home.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>

	<!-- Main Content -->
	<main id="main-content" tabindex="-1" class="site-main space-y-8">

		<!-- Browse Header -->
		<header class="browse-header max-w-7xl mx-auto flex flex-col space-y-6 py-4">

			<div class="space-y-2">
				<h1 class="text-2xl text-center">Welcome to <?= esc(setting('Site.siteTitle')) ?></h1>
				<p class="text-center"><?= esc(setting('Site.siteTagline')) ?></p>
			</div>
			
			<?php if ($showSearchForm ?? true) : ?>
				<div class="search-bar pt-2">

				<!-- Home Search Form -->
				<form
					class="mx-auto flex w-5/6 items-center gap-2 rounded-3xl border border-blaga-200 bg-white p-1.5 shadow-sm focus-within:border-blawu focus-within:ring-2 focus-within:ring-blawu/20 dark:border-blaga-700 dark:bg-blaga-950 lg:w-2/3"
					action="<?= url_to('emun.search') ?>"
					method="get"
				>
					<!-- Search Icon -->
					<span class="flex size-10 shrink-0 items-center justify-center text-blaga-400">
						<svg
							class="size-5"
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
					</span>

					<!-- Search Input -->
					<input
						aria-label="Search in <?= esc(setting('Site.siteTitle'), 'attr') ?>"
						class="min-w-0 w-full border-0 bg-transparent px-1 py-2 text-sm text-blaga-900 outline-none placeholder:text-blaga-500 focus:ring-0 dark:text-white dark:placeholder:text-blaga-400"
						type="search"
						name="q"
						placeholder="Search in <?= esc(setting('Site.siteTitle')) ?>..."
					>

					<!-- Submit -->
					<button
						class="flex shrink-0 items-center justify-center gap-2 rounded-full bg-blawu px-4 py-2.5 text-sm font-medium text-white transition hover:bg-blawu/80 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 dark:focus:ring-offset-blaga-900"
						type="submit"
						aria-label="Search"
					>
						<span class="hidden sm:inline">Search</span>

						<svg
							class="size-4 sm:hidden"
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
					</button>
				</form>

				</div>
			<?php endif ?>

		</header>

		<!-- Collections -->
		<?php if ($showCollections ?? true) : ?>
			<section class="collections-section max-w-7xl mx-auto">
				
				<h2 class="heading flex items-center space-x-2 text-xl">
					<span class="flex items-center justify-center p-2 rounded-xl bg-blawu/10 dark:bg-blaga-800/50">
						<svg class="size-5" aria-hidden="true">
							<use href="<?= theme_asset('icons/sprite.svg#archive') ?>"></use>
						</svg>
					</span>
					<span>Collections</span>
				</h2>

				<div class="collections-list overflow-y-auto pb-6 scrollbar-thin py-6">

					<?php if ($collections === []) : ?>

						<div class="flex flex-col min-h-[calc(100dvh-90px)]">
							<p>No public collections available.</p>
						</div>

					<?php else : ?>

						<ul class="flex gap-4">

							<?php foreach ($collections as $collection) : ?>

								<li class="flex shrink-0 rounded-3xl p-4 group relative w-48 bg-blaga-50 dark:bg-blaga-800/25 transition-transform duration-200 hover:-translate-y-1">

									<div class="flex flex-col">

										<div class="size-12 flex items-center justify-center rounded-2xl bg-blawu/10 dark:bg-blaga-800/50 mb-4">
											
											<svg class="size-6 text-blawu" aria-hidden="true">
												<use href="<?= theme_asset('icons/sprite.svg#collection') ?>"></use>
											</svg>

										</div>

										<h3 class="text-lg font-semibold leading-relaxed"><a class="stretched-link link-plain" href="<?= url_to('emun.collections.show', $collection['slug']) ?>"><?= esc($collection['name']) ?></a> <span class="text-sm font-normal text-blaga-600 dark:text-blaga-400">(<?= (int) $collection['item_count'] ?> items)</span></h3>
										
										<?php if (! empty($collection['description'])) : ?>
											
											<p><?= esc($collection['description']) ?></p>
										
										<?php endif ?>
											
									</div>
								</li>

							<?php endforeach ?>

						</ul>

					<?php endif ?>

				</div>
			</section>
		<?php endif ?>

		<!-- Items -->

		<?php if ($showRecentItems ?? true) : ?>
			<?= $this->include(theme_view('partials/home/recent-items')) ?>
		<?php endif ?>

	</main>

<?= $this->endSection() ?>