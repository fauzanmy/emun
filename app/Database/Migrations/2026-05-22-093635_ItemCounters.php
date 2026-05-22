<?php
/**
 * Item Counter Migration
 *
 * This migration creates a table to
 * track the number of views and downloads
 * for individual items.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemCounters extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type' => 'BIGINT',
				'null' => false,
			],
			'view_count' => [
				'type'    => 'BIGINT',
				'null'    => false,
				'default' => 0,
			],
			'download_count' => [
				'type'    => 'BIGINT',
				'null'    => false,
				'default' => 0,
			],
			'like_count' => [
				'type'    => 'BIGINT',
				'null'    => false,
				'default' => 0,
			],
			'updated_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('item_id');

			$this->forge->addKey('view_count');
			$this->forge->addKey('download_count');
			$this->forge->addKey('like_count');

		$this->forge->createTable('item_counters');

		// FK ke items
		$this->db->query('
			ALTER TABLE item_counters
			ADD CONSTRAINT fk_item_counters_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');
	}

	public function down()
	{
		$this->forge->dropTable('item_counters');
	}
}
