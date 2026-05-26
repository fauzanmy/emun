<?php

/**
 * Create item_counters table.
 *
 * Stores aggregated statistics for repository items,
 * including views, downloads, and likes.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemCounters extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			'view_count' => [
				'type'       => 'BIGINT',
				'unsigned'   => true,
				'default'    => 0,
			],

			'download_count' => [
				'type'       => 'BIGINT',
				'unsigned'   => true,
				'default'    => 0,
			],

			'like_count' => [
				'type'       => 'BIGINT',
				'unsigned'   => true,
				'default'    => 0,
			],

			'updated_at' => [
				'type' => 'DATETIME',
				'null' => true,
			],
		]);

		// One counter row per item
		$this->forge->addPrimaryKey('item_id');

		$this->forge->addKey('view_count');
		$this->forge->addKey('download_count');
		$this->forge->addKey('like_count');

		// Foreign key
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_counters_item'
		);

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('item_counters', false, $attributes);
	}

	public function down()
	{
		$this->forge->dropTable('item_counters', true);
	}
}