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
			<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" fill="currentColor" class="bi bi-cloud-plus" viewBox="0 0 16 16">
				<path d="M4 6 C4 3.791 5.791 2 8 2 C10.209 2 12 3.791 12 6 C14.209 6 16 7.791 16 10 C16 12.209 14.209 14 12 14 L4 14 C1.791 14 0 12.209 0 10 C0 7.791 1.791 6 4 6 Z M6.546 2.918 C5.252 3.294 4.338 4.714 4.328 6.062 C5.718 6.316 6.78 7.24 6.882 8.65 L6.889 8.65 C6.889 8.679 6.888 8.707 6.887 8.736 C6.889 8.781 6.89 8.827 6.89 8.872 C6.891 9.49 6.639 10.08 6.193 10.507 L6.171 10.529 C6.154 10.544 6.138 10.559 6.121 10.574 L6.083 10.607 C6.067 10.621 6.05 10.634 6.033 10.648 L6.003 10.671 C5.608 10.976 5.122 11.142 4.622 11.141 C4.584 11.141 4.547 11.14 4.509 11.138 L4.509 11.138 C3.901 11.139 2.645 10.7 2.645 9.35 C2.645 8.069 3.696 7.813 4.027 7.813 C4.622 7.813 5.115 8.243 5.165 8.83 C5.181 9.078 5.068 9.224 4.839 9.263 C4.328 9.35 3.562 9.123 3.562 9.027 C3.562 8.88 4.604 9.086 4.708 8.922 C4.744 8.865 4.638 8.599 4.508 8.481 C4.385 8.367 4.22 8.309 4.053 8.321 C3.612 8.325 3.255 8.682 3.253 9.123 C3.251 9.424 3.372 9.713 3.587 9.923 C3.803 10.133 4.095 10.246 4.396 10.236 C4.763 10.236 5.755 10.078 5.756 8.648 C5.754 8.628 5.752 8.608 5.749 8.588 L5.743 8.549 C5.739 8.523 5.734 8.498 5.729 8.473 L5.722 8.439 C5.714 8.402 5.705 8.367 5.695 8.332 L5.695 8.331 C5.686 8.301 5.677 8.271 5.667 8.241 L5.666 8.24 C5.661 8.223 5.654 8.206 5.648 8.189 L5.634 8.152 L5.634 8.15 L5.624 8.126 C5.616 8.106 5.608 8.086 5.599 8.066 L5.597 8.062 L5.579 8.025 L5.558 7.981 L5.556 7.976 C5.542 7.95 5.528 7.924 5.514 7.899 L5.51 7.892 L5.495 7.867 C5.485 7.851 5.475 7.834 5.465 7.818 L5.463 7.814 L5.461 7.811 L5.436 7.774 L5.414 7.741 L5.407 7.732 L5.391 7.709 C5.38 7.694 5.37 7.68 5.359 7.666 L5.351 7.656 C5.337 7.638 5.323 7.621 5.309 7.604 L5.3 7.594 L5.29 7.582 L5.258 7.547 L5.238 7.524 L5.226 7.511 C5.209 7.493 5.191 7.475 5.174 7.458 L5.168 7.453 L5.159 7.444 C5.141 7.427 5.124 7.41 5.106 7.394 L5.094 7.384 L5.088 7.379 C5.07 7.364 5.053 7.349 5.035 7.334 L5.015 7.318 L4.968 7.283 L4.961 7.277 L4.954 7.272 L4.938 7.26 C4.92 7.248 4.903 7.235 4.885 7.223 L4.86 7.207 L4.858 7.206 L4.825 7.185 L4.805 7.173 L4.782 7.16 L4.776 7.156 C4.759 7.146 4.741 7.137 4.724 7.127 L4.722 7.126 L4.691 7.11 C4.674 7.101 4.657 7.092 4.639 7.084 L4.627 7.079 L4.604 7.068 C4.587 7.06 4.57 7.052 4.553 7.045 L4.514 7.03 C4.497 7.023 4.481 7.017 4.464 7.011 L4.422 6.996 L4.387 6.985 L4.373 6.98 L4.369 6.979 L4.328 6.967 L4.297 6.959 L4.28 6.954 L4.232 6.943 L4.185 6.932 C4.168 6.929 4.151 6.926 4.133 6.923 L4.089 6.915 C4.07 6.912 4.051 6.91 4.032 6.908 L3.991 6.903 C3.969 6.9 3.948 6.899 3.926 6.898 L3.937 6.899 L3.926 6.898 L3.911 6.897 C3.871 6.895 3.831 6.894 3.79 6.894 C2.221 6.905 0.949 8.171 0.931 9.74 C0.913 11.31 2.155 12.605 3.724 12.652 L3.724 12.654 L11.857 12.654 L11.857 12.651 L11.858 12.651 C13.133 12.606 14.221 11.716 14.517 10.475 C14.814 9.235 14.247 7.948 13.131 7.331 C12.032 6.723 10.697 6.879 9.803 7.753 C9.78 7.776 9.742 7.775 9.72 7.751 L9.72 7.751 C9.698 7.727 9.697 7.691 9.718 7.665 C10.56 6.645 10.682 5.307 9.961 4.191 C9.229 3.059 7.841 2.541 6.546 2.918 Z" class="cls-1"/>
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