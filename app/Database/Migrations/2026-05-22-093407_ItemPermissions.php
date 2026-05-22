<?php
/**
 * Items permissions migration.
 *
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemPermissions extends Migration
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
			'group_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],
			'can_view' => [
				'type'    => 'BOOLEAN',
				'null'    => false,
				'default' => true,
			],
			'can_download' => [
				'type'    => 'BOOLEAN',
				'null'    => false,
				'default' => true,
			],
			'created_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');
		$this->forge->addKey('item_id');
		
		$this->forge->createTable('item_permissions');

		// Unique constraint item_id + group_name
		$this->db->query('
			ALTER TABLE item_permissions
			ADD CONSTRAINT uidx_item_permissions_item_group
			UNIQUE (item_id, group_name)
		');

		// FK ke items
		$this->db->query('
			ALTER TABLE item_permissions
			ADD CONSTRAINT fk_item_permissions_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');
	}

	public function down()
	{
		$this->forge->dropTable('item_permissions');
	}
}
