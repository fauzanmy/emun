<?php

/**
 * @file app/Views/dashboard/partials/menu.php
 * 
 */

	$user = auth()->user();
?>

<ul>
	<li class="logo">
		<a href="<?= url_to('dashboard') ?>">
			<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" fill="currentColor" class="size-10" viewBox="0 0 16 16">
				<path d="M4 6 C4 3.791 5.791 2 8 2 C10.209 2 12 3.791 12 6 C14.209 6 16 7.791 16 10 C16 12.209 14.209 14 12 14 L4 14 C1.791 14 0 12.209 0 10 C0 7.791 1.791 6 4 6 Z M6.546 2.918 C5.252 3.294 4.328 4.747 4.328 6.025 C5.342 6.174 6.701 6.815 6.663 8.509 C6.663 9.822 5.205 10.403 4.41 10.403 C2.989 10.403 2.017 9.226 2.017 8.92 C2.017 8.676 2.598 9.779 4.034 9.822 C4.897 9.822 5.66 9.438 5.79 8.612 C5.909 7.865 5.211 6.879 3.994 6.879 C2.298 6.879 1.092 8.248 1.092 9.746 C1.074 11.316 2.351 12.654 3.979 12.654 L11.857 12.654 L11.857 12.651 L11.858 12.651 C13.133 12.606 14.221 11.716 14.517 10.475 C14.814 9.235 14.247 7.948 13.131 7.331 C12.032 6.723 10.697 6.879 9.803 7.753 C9.78 7.776 9.742 7.775 9.72 7.751 L9.72 7.751 C9.698 7.727 9.697 7.691 9.718 7.665 C10.56 6.645 10.682 5.307 9.961 4.191 C9.229 3.059 7.841 2.541 6.546 2.918 Z"/>
			</svg>
		</a>
	</li>

	<li class="menu-toggle">
		<button id="menuToggle">&#9776;</button>
	</li>

	<li class="menu-item hidden">
		<a href="<?= url_to('emun.home') ?>">Home</a>
	</li>

	<?php if ($user?->can('dashboard.access')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard') ?>">Dashboard</a>
		</li>
	<?php endif ?>

	<?php if ($user?->can('profile.view')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.profile.index') ?>">
				Profile
			</a>
		</li>
	<?php endif ?>

	<?php if ($user?->can('users.view')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.users.index') ?>">
				Users
			</a>
		</li>
	<?php endif ?>

	<?php if (
		$user?->can('items.view.all')
		|| $user?->can('items.view.own')
		|| $user?->can('items.create')
	) : ?>
		<li class="menu-item hidden">
			<a href="<?= $user->can('items.view.all')
				? url_to('dashboard.items.index')
				: url_to('dashboard.items.create') ?>">
				Items
			</a>
		</li>
	<?php endif ?>

	<?php if ($user?->can('tags.view')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.tags.index') ?>">
				Tags
			</a>
		</li>
	<?php endif ?>

	<?php if (
		$user?->can('files.manage.all')
		|| $user?->can('files.manage.own')
	) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.media.index') ?>">
				Media Library
			</a>
		</li>
	<?php endif ?>

	<?php if ($user?->can('collections.view')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.collections.index') ?>">
				Collections
			</a>
		</li>
	<?php endif; ?>

	<?php if (
		$user?->can('settings.general')
		|| $user?->can('settings.registration')
		|| $user?->can('settings.analytics')
		|| $user?->can('settings.images')
	) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('dashboard.settings.index') ?>">
				Settings
			</a>
		</li>
	<?php endif ?>

	<?php if ($user?->can('themes.manage')) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('themes.index') ?>">
				Themes
			</a>
		</li>
	<?php endif ?>

	<?php if (auth()->loggedIn()) : ?>
		<li class="menu-item hidden">
			<a href="<?= url_to('logout') ?>">Logout</a>
		</li>
	<?php endif; ?>
</ul>