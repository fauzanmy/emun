<?php

/**
 * Create item_likes table.
 *
 * One row per like on a repository item, kept for audit and later reports
 * (likes per period, popular items, a user's liked items):
 * - signed-in users: one like per user per item (unique item_id + user_id);
 * - guests: user_id is NULL and the like is checked per IP address
 *   (in ItemLikeService, among guest rows).
 *
 * The IP address and user agent are recorded for every like, so a burst of
 * likes can be traced and removed. `item_counters.like_count` holds the
 * running total shown on the page.
 */

namespace App\Database\Migrations;

class ItemLikes extends BaseMigration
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

			// NULL for guests. FK to users is installed later.
			'user_id' => [
				'type'     => 'INT',
				'unsigned' => true,
				'null'     => true,
			],

			// IPv4 or IPv6, in full
			'ip_address' => [
				'type'       => 'VARCHAR',
				'constraint' => 45,
				'null'       => false,
			],

			'user_agent' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => true,
			],

			'created_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');

		// One like per signed-in user per item (NULL guest rows do not collide)
		$this->forge->addUniqueKey(['item_id', 'user_id'], 'item_likes_item_id_user_id');

		// Guest check: has this address liked the item?
		$this->forge->addKey(['item_id', 'ip_address'], false, false, 'item_likes_item_id_ip_address');

		$this->forge->addKey('user_id', false, false, 'item_likes_user_id');
		$this->forge->addKey('created_at', false, false, 'item_likes_created_at');

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_likes_item'
		);

		$this->forge->createTable('item_likes', false, $this->mysqlEngineAttributes());

		// FK to users (Shield) moved to AddUserForeignKeys migration
	}

	public function down()
	{
		$this->forge->dropTable('item_likes', true);
	}
}
