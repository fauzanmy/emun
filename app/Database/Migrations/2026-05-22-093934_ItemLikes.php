<?php

/**
 * Create item_likes table.
 *
 * Stores user likes for repository items.
 * Each user can like an item only once.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemLikes extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			// FK to users is installed later
			'user_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		// One like per user per item
		$this->forge->addPrimaryKey(['item_id', 'user_id']);

		$this->forge->addKey('user_id');

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_likes_item'
		);

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('item_likes', false, $attributes);

		// FK to users (Shield) moved to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('item_likes', true);
	}
}