<?php
/**
 * @file app/Views/themes/default/partials/header.php
 */
?>

<!-- Header -->
<header class="site-header">
	<div class="flex items-center relative">
		<div class="site-branding flex items-center space-x-2 pr-4 group">
			<div class="site-logo">
				<a href="<?= url_to('emun.home') ?>" class="link-plain" aria-label="<?= esc((setting('Site.siteTitle') ?: 'Emun Repository') . ' home', 'attr') ?>">
					<?php if (site_has_custom_logo()) : ?>
						<img
							class="block h-10 w-auto max-w-48"
							src="<?= esc(site_logo_url()) ?>"
							alt=""
						>
					<?php else : ?>
						<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="size-10" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
							<path d="M4 6 C4 3.791 5.791 2 8 2 C10.209 2 12 3.791 12 6 C14.209 6 16 7.791 16 10 C16 12.209 14.209 14 12 14 L4 14 C1.791 14 0 12.209 0 10 C0 7.791 1.791 6 4 6 Z M6.546 2.918 C5.252 3.294 4.328 4.747 4.328 6.025 C5.342 6.174 6.701 6.815 6.663 8.509 C6.663 9.822 5.205 10.403 4.41 10.403 C2.989 10.403 2.017 9.226 2.017 8.92 C2.017 8.676 2.598 9.779 4.034 9.822 C4.897 9.822 5.66 9.438 5.79 8.612 C5.909 7.865 5.211 6.879 3.994 6.879 C2.298 6.879 1.092 8.248 1.092 9.746 C1.074 11.316 2.351 12.654 3.979 12.654 L11.857 12.654 L11.857 12.651 L11.858 12.651 C13.133 12.606 14.221 11.716 14.517 10.475 C14.814 9.235 14.247 7.948 13.131 7.331 C12.032 6.723 10.697 6.879 9.803 7.753 C9.78 7.776 9.742 7.775 9.72 7.751 L9.72 7.751 C9.698 7.727 9.697 7.691 9.718 7.665 C10.56 6.645 10.682 5.307 9.961 4.191 C9.229 3.059 7.841 2.541 6.546 2.918 Z"/>
						</svg>
					<?php endif ?>
				</a>
			</div>
			<div class="site-branding-text">
				<p class="text-xl font-bold"><a class="link-plain" href="<?= url_to('emun.home') ?>"><?= esc(setting('Site.siteTitle')) ?></a></p>
 			</div>
		</div>
		<div class="ml-auto flex items-center">
			<button
				class="theme-toggle flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69"
				aria-label="Switch between dark and light mode"
				type="button"
			>
				<svg class="size-5.5 text-blaga-900 dark:text-blaga-100" aria-hidden="true">
					<use href="#sun"></use>
				</svg>
			</button>

			<?php if (auth()->user()?->can('dashboard.access')) : ?>
				<a href="<?= url_to('dashboard') ?>" aria-label="Dashboard" title="Dashboard" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#speedometer') ?>"></use>
					</svg>
				</a>
			<?php endif ?>

			<?php if (auth()->loggedIn()) : ?>
				<a href="<?= url_to('logout') ?>" aria-label="Log out" title="Log out" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#power') ?>"></use>
					</svg>
				</a>
			<?php else : ?>
				<a href="<?= url_to('login') ?>" aria-label="Log in" title="Log in" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#person') ?>"></use>
					</svg>
				</a>
			<?php endif ?>
		</div>
	</div>
</header>