<?php
/**
 * Item like table migration. 
 * 
 * This table will store the likes for
 * items. This table will be used to track the
 * likes for items.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemLikes extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type' => 'BIGINT',
				'null' => false,
			],
			'user_id' => [
				'type' => 'INT',
				'null' => false,
			],
			'created_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey(['item_id', 'user_id']);
		$this->forge->addKey('user_id');

		$this->forge->createTable('item_likes');

		// FK ke items
		$this->db->query('
			ALTER TABLE item_likes
			ADD CONSTRAINT fk_item_likes_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');

		// FK ke users
		$this->db->query('
			ALTER TABLE item_likes
			ADD CONSTRAINT fk_item_likes_user
			FOREIGN KEY (user_id) REFERENCES users(id)
			ON DELETE CASCADE
		');
	}

	public function down()
	{
		$this->forge->dropTable('item_likes');
	}
}
