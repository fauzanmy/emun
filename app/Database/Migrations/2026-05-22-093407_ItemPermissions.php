<?php

/**
 * Create item_permissions table.
 *
 * Stores access permissions for repository items
 * based on user groups.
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
				'unsigned'       => true,
				'auto_increment' => true,
			],

			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			'group_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],

			'can_view' => [
				'type'    => 'BOOLEAN',
				'default' => true,
			],

			'can_download' => [
				'type'    => 'BOOLEAN',
				'default' => true,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		$this->forge->addKey('item_id');

		// Prevent duplicate group permissions
		$this->forge->addUniqueKey(
			['item_id', 'group_name'],
			'uidx_item_permissions_item_group'
		);

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_permissions_item'
		);

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('item_permissions', false, $attributes);
	}

	public function down()
	{
		$this->forge->dropTable('item_permissions', true);
	}
}