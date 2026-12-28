<?php

/**
 * Migration to create object text, chunk, and GDPR entity tables.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Builds the schema required for enhanced text extraction and GDPR tracking.
 */
class Version1Date20251116000000 extends SimpleMigrationStep {
	/**
	 * The columns of openregister_object_texts: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const OBJECT_TEXT_COLUMNS = [
		'id'                => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'              => [Types::STRING, ['length' => 64, 'notnull' => true]],
		'object_id'         => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'register'          => [Types::STRING, ['length' => 255, 'notnull' => true]],
		'schema'            => [Types::STRING, ['length' => 255, 'notnull' => true]],
		'text_blob'         => [Types::TEXT, ['notnull' => true]],
		'text_length'       => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'property_map'      => [Types::JSON, ['notnull' => false]],
		'extraction_status' => [Types::STRING, ['length' => 32, 'default' => 'completed', 'notnull' => true]],
		'chunked'           => [Types::BOOLEAN, ['default' => false, 'notnull' => true]],
		'chunk_count'       => [Types::INTEGER, ['default' => 0, 'notnull' => true]],
		'owner'             => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'organisation'      => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'created_at'        => [Types::DATETIME, ['notnull' => true]],
		'updated_at'        => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_object_texts: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const OBJECT_TEXT_INDEXES = [
		'object_texts_uuid_idx'     => [['uuid'], true],
		'object_texts_object_idx'   => [['object_id'], false],
		'object_texts_register_idx' => [['register'], false],
		'object_texts_schema_idx'   => [['schema'], false],
		'object_texts_owner_idx'    => [['owner'], false],
		'object_texts_org_idx'      => [['organisation'], false],
	];

	/**
	 * The columns of openregister_chunks: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CHUNK_COLUMNS = [
		'id'                  => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'                => [Types::STRING, ['length' => 64, 'notnull' => true]],
		'source_type'         => [Types::STRING, ['length' => 50, 'notnull' => true]],
		'source_id'           => [Types::BIGINT, ['notnull' => true]],
		'text_content'        => [Types::TEXT, ['notnull' => true]],
		'start_offset'        => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'end_offset'          => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'chunk_index'         => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'position_reference'  => [Types::JSON, ['notnull' => false]],
		'language'            => [Types::STRING, ['length' => 10, 'notnull' => false]],
		'language_level'      => [Types::STRING, ['length' => 20, 'notnull' => false]],
		'language_confidence' => [Types::DECIMAL, ['precision' => 3, 'scale' => 2, 'default' => 0, 'notnull' => false]],
		'detection_method'    => [Types::STRING, ['length' => 50, 'notnull' => false]],
		'indexed'             => [Types::BOOLEAN, ['default' => false, 'notnull' => true]],
		'embedding_provider'  => [Types::STRING, ['length' => 100, 'notnull' => false]],
		'overlap_size'        => [Types::INTEGER, ['default' => 0, 'notnull' => true]],
		'vectorized'          => [Types::BOOLEAN, ['default' => false, 'notnull' => true]],
		'owner'               => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'organisation'        => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'created_at'          => [Types::DATETIME, ['notnull' => true]],
		'updated_at'          => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_chunks: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const CHUNK_INDEXES = [
		'chunks_uuid_idx'     => [['uuid'], true],
		'chunks_source_idx'   => [['source_type', 'source_id'], false],
		'chunks_language_idx' => [['language'], false],
		'chunks_level_idx'    => [['language_level'], false],
		'chunks_indexed_idx'  => [['indexed'], false],
		'chunks_vector_idx'   => [['vectorized'], false],
		'chunks_owner_idx'    => [['owner'], false],
		'chunks_org_idx'      => [['organisation'], false],
	];

	/**
	 * The columns of openregister_entities: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const ENTITY_COLUMNS = [
		'id'                   => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'                 => [Types::STRING, ['length' => 64, 'notnull' => true]],
		'type'                 => [Types::STRING, ['length' => 50, 'notnull' => true]],
		'value'                => [Types::TEXT, ['notnull' => true]],
		'category'             => [Types::STRING, ['length' => 50, 'notnull' => true]],
		'belongs_to_entity_id' => [Types::BIGINT, ['notnull' => false]],
		'metadata'             => [Types::JSON, ['notnull' => false]],
		'owner'                => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'organisation'         => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'detected_at'          => [Types::DATETIME, ['notnull' => true]],
		'updated_at'           => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_entities: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const ENTITY_INDEXES = [
		'entities_uuid_idx'     => [['uuid'], true],
		'entities_type_idx'     => [['type'], false],
		'entities_category_idx' => [['category'], false],
		'entities_parent_idx'   => [['belongs_to_entity_id'], false],
		'entities_owner_idx'    => [['owner'], false],
		'entities_org_idx'      => [['organisation'], false],
	];

	/**
	 * The columns of openregister_entity_relations: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const ENTITY_RELATION_COLUMNS = [
		'id'               => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'entity_id'        => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'chunk_id'         => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'role'             => [Types::STRING, ['length' => 50, 'notnull' => false]],
		'file_id'          => [Types::BIGINT, ['notnull' => false]],
		'object_id'        => [Types::BIGINT, ['notnull' => false]],
		'email_id'         => [Types::BIGINT, ['notnull' => false]],
		'position_start'   => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'position_end'     => [Types::INTEGER, ['notnull' => true, 'default' => 0]],
		'confidence'       => [Types::DECIMAL, ['precision' => 3, 'scale' => 2, 'default' => 0, 'notnull' => true]],
		'detection_method' => [Types::STRING, ['length' => 50, 'notnull' => true]],
		'context'          => [Types::TEXT, ['notnull' => false]],
		'anonymized'       => [Types::BOOLEAN, ['default' => false, 'notnull' => true]],
		'anonymized_value' => [Types::STRING, ['length' => 255, 'notnull' => false]],
		'created_at'       => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The indexes of openregister_entity_relations: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private const ENTITY_RELATION_INDEXES = [
		'entity_relations_entity_idx' => [['entity_id'], false],
		'entity_relations_chunk_idx'  => [['chunk_id'], false],
		'entity_relations_role_idx'   => [['role'], false],
		'entity_relations_file_idx'   => [['file_id'], false],
		'entity_relations_object_idx' => [['object_id'], false],
		'entity_relations_email_idx'  => [['email_id'], false],
		'entity_relations_anon_idx'   => [['anonymized'], false],
	];

	/**
	 * The tables this migration creates, in creation order: name => [columns, indexes].
	 *
	 * @var array<string, array{0: array<string, array{0: string, 1: array<string, mixed>}>, 1: array<string, array{0: list<string>, 1: bool}>}>
	 */
	private const TABLES = [
		'openregister_object_texts'     => [self::OBJECT_TEXT_COLUMNS, self::OBJECT_TEXT_INDEXES],
		'openregister_chunks'           => [self::CHUNK_COLUMNS, self::CHUNK_INDEXES],
		'openregister_entities'         => [self::ENTITY_COLUMNS, self::ENTITY_INDEXES],
		'openregister_entity_relations' => [self::ENTITY_RELATION_COLUMNS, self::ENTITY_RELATION_INDEXES],
	];

	/**
	 * Apply schema changes.
	 *
	 * @param IOutput $output Output helper.
	 * @param Closure $schemaClosure Schema factory.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper Updated schema.
	 *
	 * @psalm-suppress UnusedParam $options is required by interface but not used
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each table is created only when it is missing; no foreign keys, integrity is kept by the application.
		foreach (self::TABLES as $tableName => [$columns, $indexes]) {
			if ($schema->hasTable($tableName) === true) {
				$output->info(message: 'ℹ️  Table ' . $tableName . ' already exists, skipping.');
				continue;
			}

			(new TableBlueprint(columns: $columns, indexes: $indexes))->createIn(schema: $schema, tableName: $tableName);
			$output->info(message: '✅ Created ' . $tableName . ' table.');
		}

		return $schema;
	}//end changeSchema()
}//end class
