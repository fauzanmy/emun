<?php

namespace Config;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Tags\TagService;
use App\Models\ItemTagModel;
use App\Models\TagModel;
use CodeIgniter\Config\BaseService;

/**
 * Services Configuration file.
 *
 * Services are simply other classes/libraries that the system uses
 * to do its job. This is used by CodeIgniter to allow the core of the
 * framework to be swapped out easily without affecting the usage within
 * the rest of your application.
 *
 * This file holds any application-specific services, or service overrides
 * that you might need.
 */
class Services extends BaseService
{
	/**
	 * Return the storage manager service.
	 *
	 * @param bool $getShared Whether to return the shared instance.
	 */
	public static function storage(
		bool $getShared = true
	): StorageManager {
		if ($getShared) {
			return static::getSharedInstance('storage');
		}

		return new StorageManager(config(Storage::class));
	}

	/**
	 * Return the metadata schema manager.
	 *
	 * Shared so schema files are read from disk once per request.
	 *
	 * @param bool $getShared Whether to return the shared instance.
	 */
	public static function metadataSchemas(
		bool $getShared = true
	): MetadataSchemaManager {
		if ($getShared) {
			return static::getSharedInstance('metadataSchemas');
		}

		return new MetadataSchemaManager();
	}

	/**
	 * Return the metadata service (schemas, normalization, validation, form).
	 *
	 * @param bool $getShared Whether to return the shared instance.
	 */
	public static function metadata(
		bool $getShared = true
	): MetadataService {
		if ($getShared) {
			return static::getSharedInstance('metadata');
		}

		return new MetadataService(
			static::metadataSchemas($getShared),
			new FieldTypeRegistry()
		);
	}

	/**
	 * Return the tag management service.
	 *
	 * @param bool $getShared Whether to return the shared instance.
	 */
	public static function tags(
		bool $getShared = true
	): TagService {
		if ($getShared) {
			return static::getSharedInstance('tags');
		}

		return new TagService(
			new TagModel(),
			new ItemTagModel()
		);
	}

}
