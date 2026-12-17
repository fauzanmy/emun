<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter Shield.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

class AuthGroups extends ShieldAuthGroups
{
	/**
	 * --------------------------------------------------------------------
	 * Default Group
	 * --------------------------------------------------------------------
	 * The group that a newly registered user is added to.
	 */
	public string $defaultGroup = 'user';

	/**
	 * --------------------------------------------------------------------
	 * Groups
	 * --------------------------------------------------------------------
	 * An associative array of the available groups in the system, where the keys
	 * are the group names and the values are arrays of the group info.
	 *
	 * Whatever value you assign as the key will be used to refer to the group
	 * when using functions such as:
	 *      $user->addGroup('superadmin');
	 *
	 * @var array<string, array<string, string>>
	 *
	 * @see https://codeigniter4.github.io/shield/quick_start_guide/using_authorization/#change-available-groups for more info
	 */
	public array $groups = [
		'superadmin' => [
			'title'       => 'Super Admin',
			'description' => 'Complete control of the site.',
		],
		'admin' => [
			'title'       => 'Admin',
			'description' => 'Day to day administrators of the site.',
		],
		'editor' => [
			'title'       => 'Editor',
			'description' => 'Librarian and reviewer',
		],
		'author' => [
			'title'       => 'Author',
			'description' => 'Content contributor',
		],
		'user' => [
			'title'       => 'User',
			'description' => 'General users of the site. Often customers.',
		],
	];

	/**
	 * --------------------------------------------------------------------
	 * Permissions
	 * --------------------------------------------------------------------
	 * The available permissions in the system.
	 *
	 * If a permission is not listed here it cannot be used.
	 */

	public array $permissions = [
		// Dashboard & Profile
		'dashboard.access'  => 'Access dashboard',
		'profile.view'      => 'View own profile',
		'profile.edit'      => 'Edit own profile',
		'profile.password'  => 'Change own password',

		// Items
		'items.view.all'     => 'View all manageable items',
		'items.view.own'     => 'View own items',
		'items.create'       => 'Create items',
		'items.assign_owner' => 'Assign items to other user accounts',
		'items.edit.all'     => 'Edit all manageable items',
		'items.edit.own'     => 'Edit own items',
		'items.publish'      => 'Publish items',
		'items.unpublish'    => 'Unpublish items',
		'items.lock'         => 'Lock and unlock items',
		'items.delete'       => 'Soft delete items',
		'items.restore'      => 'Restore soft-deleted items',
		'items.force_delete'  => 'Permanently delete items',
		'items.bulk'         => 'Execute bulk item operations',

		// Tags
		'tags.view'   => 'View tag management list',
		'tags.create' => 'Create tags',
		'tags.edit'   => 'Edit tags',
		'tags.delete' => 'Delete tags',
		'tags.assign' => 'Assign existing tags to items',

		// Files
		'files.manage.all'   => 'Manage files of all manageable items',
		'files.manage.own'   => 'Manage files of own items',
		'files.upload.batch' => 'Upload multiple files in a batch',
		'files.access.private' => 'Access private files',

		// Media (thumbnail assets)
		'media.view'       => 'View the media gallery',
		'media.use'        => 'Use gallery media as item thumbnails',
		'media.manage.all' => 'Manage all media regardless of owner',

		// Collections
		'collections.view'   => 'View collection management list',
		'collections.create' => 'Create collections',
		'collections.edit'   => 'Edit collections',
		'collections.delete' => 'Delete collections',

		// Users
		'users.view'         => 'View user list',
		'users.create'       => 'Create users',
		'users.manage_roles' => 'Assign roles when creating users',
		'users.activate'     => 'Resend account activation emails',

		// Settings
		'settings.general'      => 'Manage general settings',
		'settings.registration' => 'Manage registration settings',
		'settings.upload'       => 'Manage upload settings',
		'settings.analytics'    => 'Manage analytics and tracking code',
		'settings.images'       => 'Manage image processing settings',

		// Themes
		'themes.manage' => 'Install, activate, and delete themes',

		// System
		'system.backup'  => 'Create and manage backups',
		'system.restore' => 'Restore application backups',
	];

	/**
	 * --------------------------------------------------------------------
	 * Permissions Matrix
	 * --------------------------------------------------------------------
	 * Maps permissions to groups.
	 *
	 * This defines group-level permissions.
	 */

	public array $matrix = [
		'superadmin' => [
			// Dashboard & Profile
			'dashboard.access',
			'profile.view',
			'profile.edit',
			'profile.password',

			// Items
			'items.view.all',
			'items.view.own',
			'items.create',
			'items.assign_owner',
			'items.edit.all',
			'items.edit.own',
			'items.publish',
			'items.unpublish',
			'items.lock',
			'items.delete',
			'items.restore',
			'items.force_delete',
			'items.bulk',

			// Tags
			'tags.view',
			'tags.create',
			'tags.edit',
			'tags.delete',
			'tags.assign',

			// Files
			'files.manage.all',
			'files.manage.own',
			'files.upload.batch',
			'files.access.private',

			// Media
			'media.view',
			'media.use',
			'media.manage.all',

			// Collections
			'collections.view',
			'collections.create',
			'collections.edit',
			'collections.delete',

			// Users
			'users.view',
			'users.create',
			'users.manage_roles',
			'users.activate',

			// Settings
			'settings.general',
			'settings.registration',
			'settings.upload',
			'settings.images',
			'settings.analytics',

			// Themes & System
			'themes.manage',
		],

		'admin' => [
			// Dashboard & Profile
			'dashboard.access',
			'profile.view',
			'profile.edit',
			'profile.password',

			// Items
			'items.view.all',
			'items.create',
			'items.assign_owner',
			'items.edit.all',
			'items.publish',
			'items.unpublish',
			'items.lock',
			'items.unpublish',
			'items.delete',
			'items.force_delete',
			'items.restore',
			'items.bulk',

			// Tags
			'tags.view',
			'tags.create',
			'tags.edit',
			'tags.delete',
			'tags.assign',

			// Files
			'files.manage.all',
			'files.upload.batch',
			'files.access.private',

			// Media
			'media.view',
			'media.use',
			'media.manage.all',

			// Collections
			'collections.view',
			'collections.create',
			'collections.edit',
			'collections.delete',

			// Users
			'users.view',
			'users.create',
			'users.manage_roles',
			'users.activate',

			// Settings
			'settings.general',
			'settings.registration',
			'settings.upload',
			'settings.images',
		],

		'editor' => [
			// Dashboard & Profile
			'dashboard.access',
			'profile.view',
			'profile.edit',
			'profile.password',

			// Items
			'items.view.all',
			'items.create',
			'items.assign_owner',
			'items.edit.all',
			'items.publish',
			'items.unpublish',
			'items.lock',
			'items.unpublish',
			'items.delete',
			'items.restore',
			'items.bulk',

			// Tags
			'tags.view',
			'tags.create',
			'tags.edit',
			'tags.delete',
			'tags.assign',

			// Files
			'files.manage.all',
			'files.upload.batch',

			// Media
			'media.view',
			'media.use',
			'media.manage.all',

			// Collections
			'collections.view',
			'collections.create',
			'collections.edit',
		],

		'author' => [
			// Dashboard & Profile
			'dashboard.access',
			'profile.view',
			'profile.edit',
			'profile.password',

			// Items
			'items.view.own',
			'items.create',
			'items.edit.own',
			
			// Tags
			'tags.assign',

			// Files
			'files.manage.own',
			'files.access.private',

			// Media
			'media.view',
			'media.use',
		],

		'user' => [
			// Dashboard & Profile
			'dashboard.access',
			'profile.view',
			'profile.edit',
			'profile.password',
		],
	];

}
