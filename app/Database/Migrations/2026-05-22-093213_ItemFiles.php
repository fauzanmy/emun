<?php
/**
 * Items Files Migration
 */

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ItemFiles extends Migration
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
			'kind' => [
				'type'       => 'VARCHAR',
				'constraint' => 30,
				'null'       => false,
				'default'    => 'original',
			],
			'original_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],
			'stored_name' => [
				'type'       => 'VARCHAR',
				'constraint' => 255,
				'null'       => false,
			],
			'is_primary' => [
				'type'    => 'BOOLEAN',
				'null'    => false,
				'default' => false,
			],
			'disk' => [
				'type'       => 'VARCHAR',
				'constraint' => 50,
				'null'       => false,
				'default'    => 'local',
			],
			'path' => [
				'type'       => 'VARCHAR',
				'constraint' => 500,
				'null'       => false,
			],
			'mime_type' => [
				'type'       => 'VARCHAR',
				'constraint' => 100,
				'null'       => true,
			],
			'extension' => [
				'type'       => 'VARCHAR',
				'constraint' => 20,
				'null'       => true,
			],
			'file_size' => [
				'type' => 'BIGINT',
				'null' => true,
			],
			'checksum' => [
				'type'       => 'CHAR',
				'constraint' => 64,
				'null'       => true,
			],
			'created_at' => [
				'type' => 'TIMESTAMP',
				'null' => true,
			],
		]);

		$this->forge->addPrimaryKey('id');
	   
			$this->forge->addKey('item_id');
				$this->forge->addKey('kind');
				$this->forge->addKey('checksum');

		$this->forge->createTable('item_files');

		// CHECK constraint untuk kind
		$this->db->query("
			ALTER TABLE item_files
			ADD CONSTRAINT chk_item_files_kind
			CHECK (kind IN ('original', 'preview', 'thumbnail', 'attachment'))
		");

		// FK ke items
		$this->db->query('
			ALTER TABLE item_files
			ADD CONSTRAINT fk_item_files_item
			FOREIGN KEY (item_id) REFERENCES items(id)
			ON DELETE CASCADE
		');
		
		$this->db->query("
			CREATE UNIQUE INDEX uidx_item_files_primary
			ON item_files(item_id)
			WHERE is_primary = true
		");
	}

	public function down()
	{
		$this->forge->dropTable('item_files');
	}
}
