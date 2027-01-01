<?php

/**
 * OpenRegister Migration
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration step for creating openregister_files table
 *
 * FIXME Auto-generated migration step: Please modify to your needs!
 */
class Version1Date20241216094112 extends SimpleMigrationStep {
	/**
	 * The openregister_files columns: name => [type, options]. `file_path` was added without options and then
	 * made nullable with a null default, which these options do the same way.
	 */
	private const FILE_COLUMNS = [
		'id'           => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'length' => 255]],
		'uuid'         => [Types::STRING, ['notnull' => true, 'length' => 255]],
		'filename'     => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'download_url' => [Types::STRING, ['notnull' => false, 'length' => 1023]],
		'share_url'    => [Types::STRING, ['notnull' => false, 'length' => 1023]],
		'access_url'   => [Types::STRING, ['notnull' => false, 'length' => 1023]],
		'extension'    => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'checksum'     => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'source'       => [Types::INTEGER, ['notnull' => false, 'length' => 255]],
		'user_id'      => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'created'      => [Types::DATETIME_IMMUTABLE, ['notnull' => true, 'length' => 255]],
		'updated'      => [Types::DATETIME, ['notnull' => true, 'length' => 255]],
		'file_path'    => [Types::STRING, ['notnull' => false, 'default' => null]],
	];

	/**
	 * Execute actions before schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end preSchemaChange()

	/**
	 * Apply schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_files') === false) {
			(new TableBlueprint(columns: self::FILE_COLUMNS))->createIn(schema: $schema, tableName: 'openregister_files');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Execute actions after schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end postSchemaChange()
}//end class
