<!-- Header -->
<header class="site-header">
	<div class="flex items-center relative">
		<div class="site-branding flex items-center space-x-2 pr-4 group">
			<div class="site-logo">
				<a href="<?= url_to('emun.home') ?>" class="link-plain">
					<?php if (site_has_custom_logo()) : ?>
						<img
							src="<?= esc(site_logo_url()) ?>"
							alt=""
							style="display:block;height:2.5rem;width:auto;max-width:12rem"
						>
					<?php else : ?>
						<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="size-10" viewBox="0 0 16 16">
							<path class="group-hover:animate-pulse" fill-rule="evenodd" d="M8 5.5a.5.5 0 0 1 .5.5v1.5H10a.5.5 0 0 1 0 1H8.5V10a.5.5 0 0 1-1 0V8.5H6a.5.5 0 0 1 0-1h1.5V6a.5.5 0 0 1 .5-.5"/>
							<path d="M4.406 3.342A5.53 5.53 0 0 1 8 2c2.69 0 4.923 2 5.166 4.579C14.758 6.804 16 8.137 16 9.773 16 11.569 14.502 13 12.687 13H3.781C1.708 13 0 11.366 0 9.318c0-1.763 1.266-3.223 2.942-3.593.143-.863.698-1.723 1.464-2.383m.653.757c-.757.653-1.153 1.44-1.153 2.056v.448l-.445.049C2.064 6.805 1 7.952 1 9.318 1 10.785 2.23 12 3.781 12h8.906C13.98 12 15 10.988 15 9.773c0-1.216-1.02-2.228-2.313-2.228h-.5v-.5C12.188 4.825 10.328 3 8 3a4.53 4.53 0 0 0-2.941 1.1z"/>
						</svg>
					<?php endif ?>
				</a>
			</div>
			<div class="site-branding-text">
				<h1 class="text-xl font-bold"><a class="link-plain" href="<?= url_to('emun.home') ?>"><?= esc(setting('Site.siteTitle')) ?></a></h1>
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
				<a href="<?= url_to('dashboard') ?>" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#speedometer') ?>"></use>
					</svg>
				</a>
			<?php endif ?>

			<?php if (auth()->loggedIn()) : ?>
				<a href="<?= url_to('logout') ?>" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#power') ?>"></use>
					</svg>
				</a>
			<?php else : ?>
				<a href="<?= url_to('login') ?>" class="btn flex items-center justify-center cursor-pointer size-10 hover:bg-blaga-100/69 active:bg-primary rounded-full transition-colors dark:hover:bg-blaga-800/69">
					<svg class="size-6.5" aria-hidden="true">
						<use href="<?= theme_asset('icons/sprite.svg#person') ?>"></use>
					</svg>
				</a>
			<?php endif ?>
		</div>
	</div>
</header>