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

		// items.uploaded_by -> users.id
		$this->db->query("
			ALTER TABLE items
			ADD CONSTRAINT fk_items_uploaded_by
			FOREIGN KEY (uploaded_by)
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
		// Drop foreign keys in reverse order

		$this->db->query("
			ALTER TABLE item_likes
			DROP FOREIGN KEY fk_item_likes_user
		");

		$this->db->query("
			ALTER TABLE item_events
			DROP FOREIGN KEY fk_item_events_user
		");

		$this->db->query("
			ALTER TABLE activity_logs
			DROP FOREIGN KEY fk_activity_logs_user
		");

		$this->db->query("
			ALTER TABLE items
			DROP FOREIGN KEY fk_items_uploaded_by
		");

		$this->db->query("
			ALTER TABLE collections
			DROP FOREIGN KEY fk_collections_created_by
		");
	}
}