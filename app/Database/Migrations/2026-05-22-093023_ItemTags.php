<?php
/**
 * Items Tags Migration
 * 
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemTags extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type' => 'BIGINT',
				'null' => false,
			],
			'tag_id' => [
				'type' => 'INT',
				'null' => false,
			],
		]);

		$this->forge->addPrimaryKey(['item_id', 'tag_id']);
		$this->forge->addKey('tag_id');

		$this->forge->createTable('item_tags');

		// FK ke items
		$this->db->query('
			ALTER TABLE item_tags
			ADD CONSTRAINT fk_item_tags_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');

		// FK ke tags
		$this->db->query('
			ALTER TABLE item_tags
			ADD CONSTRAINT fk_item_tags_tag
			FOREIGN KEY (tag_id) REFERENCES tags(id)
			ON DELETE CASCADE
		');
	}

	public function down()
	{
		$this->forge->dropTable('item_tags');
	}
}
