<?php
/**
 * Item event migration. 
 * 
 * This migration creates a table to store events
 * related to items.
 * 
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
				'auto_increment' => true,
			],
			'item_id' => [
				'type' => 'BIGINT',
				'null' => false,
			],
			'user_id' => [
				'type' => 'INT',
				'null' => true,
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
				'type' => 'TIMESTAMP',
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

		$this->forge->createTable('item_events');

		// CHECK constraint untuk event_type
		$this->db->query("
			ALTER TABLE item_events
			ADD CONSTRAINT chk_item_events_type
			CHECK (event_type IN ('view', 'download', 'like', 'unlike'))
		");

		// FK ke items
		$this->db->query('
			ALTER TABLE item_events
			ADD CONSTRAINT fk_item_events_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');

		// FK ke users — SET NULL karena guest boleh trigger event
		$this->db->query('
			ALTER TABLE item_events
			ADD CONSTRAINT fk_item_events_user
			FOREIGN KEY (user_id) REFERENCES users(id)
			ON DELETE SET NULL
		');
	}

	public function down()
	{
		$this->forge->dropTable('item_events');
	}
}
