<?php

/**
 * Create item_tags pivot table.
 *
 * Many-to-many relationship between items and tags.
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemTags extends Migration
{
	public function up()
	{
		$this->forge->addField([
			'item_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],

			'tag_id' => [
				'type'     => 'BIGINT',
				'unsigned' => true,
				'null'     => false,
			],
		]);

		// Composite primary key
		$this->forge->addPrimaryKey(['item_id', 'tag_id']);

		$this->forge->addKey('tag_id');

		// Foreign keys
		$this->forge->addForeignKey(
			'item_id',
			'items',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_tags_item'
		);

		$this->forge->addForeignKey(
			'tag_id',
			'tags',
			'id',
			'CASCADE',
			'CASCADE',
			'fk_item_tags_tag'
		);

		$attributes = [
			'ENGINE' => 'InnoDB',
		];

		$this->forge->createTable('item_tags', false, $attributes);
	}

	public function down()
	{
		$this->forge->dropTable('item_tags', true);
	}
}