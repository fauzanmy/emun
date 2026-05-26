<?php

/**
 * Create item_events table.
 *
 * Stores user interaction events related to repository items,
 * such as views, downloads, and likes.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemEvents extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'id' => [
				'type'           => 'BIGINT',
				'unsigned'       => true,
				'auto_increment' => true,
			],

			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			// FK to users is installed later
			'user_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => true,
			],

			'session_id' => [
				'type'       => 'VARCHAR',
				'constraint' => 120,
				'null'       => true,
			],

			'event_type' => [
				'type'       => 'VARCHAR',
				'constraint' => 30,
				'null'       => false,
			],

			'ip_address' => [
				'type'       => 'VARCHAR',
				'constraint' => 45,
				'null'       => true,
			],

			'user_agent' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => true,
			],

			'referer' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => true,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => false,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addKey('item_id');
		$this->forge->addKey('user_id');
		$this->forge->addKey('session_id');
		$this->forge->addKey('event_type');
		$this->forge->addKey('created_at');

		$this->forge->addKey(['item_id', 'event_type']);
		$this->forge->addKey(['item_id', 'created_at']);

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_events_item'
		);

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('item_events', false, $attributes);

		// CHECK constraint for event type
		$this->db->query("
			ALTER TABLE item_events
			ADD CONSTRAINT chk_item_events_type
			CHECK (
				event_type IN (
					'view',
					'download',
					'like',
					'unlike'
				)
			)
		");

		// FK to users (Shield) moved to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('item_events', true);
	}
}