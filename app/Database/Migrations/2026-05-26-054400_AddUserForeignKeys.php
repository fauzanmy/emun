<?php

/**
 * Add foreign key constraints to Shield users table.
 *
 * This migration attaches repository tables
 * to the authentication users table provided
 * by CodeIgniter Shield.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUserForeignKeys extends Migration
{
	protected string $userTable;

	public function __construct()
	{
		parent::__construct();

		$this->userTable = config('Auth')->tables['users'];
	}

	public function up()
	{
		// collections.created_by -> users.id
		$this->db->query("
			ALTER TABLE collections
			ADD CONSTRAINT fk_collections_created_by
			FOREIGN KEY (created_by)
			REFERENCES {$this->userTable}(id)
			ON DELETE RESTRICT
		");

		// items.created_by -> users.id
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT fk_items_created_by
			FOREIGN KEY (created_by)
			REFERENCES {$this->userTable}(id)
			ON DELETE RESTRICT
		");

		// items.owner_id -> users.id
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT fk_items_owner
			FOREIGN KEY (owner_id)
			REFERENCES {$this->userTable}(id)
			ON DELETE RESTRICT
		");

		// activity_logs.user_id -> users.id
		$this->db->query("
			ALTER TABLE activity_logs
			ADD CONSTRAINT fk_activity_logs_user
			FOREIGN KEY (user_id)
			REFERENCES {$this->userTable}(id)
			ON DELETE SET NULL
		");

		// item_events.user_id -> users.id
		$this->db->query("
			ALTER TABLE item_events
			ADD CONSTRAINT fk_item_events_user
			FOREIGN KEY (user_id)
			REFERENCES {$this->userTable}(id)
			ON DELETE SET NULL
		");

		// item_likes.user_id -> users.id
		$this->db->query("
			ALTER TABLE item_likes
			ADD CONSTRAINT fk_item_likes_user
			FOREIGN KEY (user_id)
			REFERENCES {$this->userTable}(id)
			ON DELETE CASCADE
		");
	}

	public function down()
	{
		$constraints = [
			['item_likes', 'fk_item_likes_user'],
			['item_events', 'fk_item_events_user'],
			['activity_logs', 'fk_activity_logs_user'],
			['items', 'fk_items_owner'],
			['items', 'fk_items_created_by'],
			['collections', 'fk_collections_created_by'],
		];

		foreach ($constraints as [$table, $constraint]) {
			if ($this->db->DBDriver === 'Postgre') {
				$this->db->query(
					"ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}"
				);
			} elseif ($this->db->DBDriver === 'MySQLi') {
				$this->db->query(
					"ALTER TABLE {$table} DROP FOREIGN KEY {$constraint}"
				);
			} else {
				throw new \RuntimeException(
					'Unsupported database driver for foreign key rollback: '
					. $this->db->DBDriver
				);
			}
		}
	}
}