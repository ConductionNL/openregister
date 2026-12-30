<?php

/**
 * Tier-2 talk integration migration.
 *
 * Ensures the `openregister_talk_links` table exists with the full
 * Tier-2 schema:
 *
 *  - id (bigint, PK, autoincrement)
 *  - object_uuid (string 36, not null)
 *  - register_id (bigint unsigned, not null)
 *  - schema_id (bigint unsigned, nullable)
 *  - room_token (string 64, not null) — Talk room token (canonical id)
 *  - room_id (bigint, nullable) — Talk Room::id (legacy numeric id)
 *  - room_name (string 255, nullable) — cached display name
 *  - room_type (int, nullable) — Talk Room::TYPE_* (1..6)
 *  - subtitle (string 255, nullable) — cached human-readable type label
 *  - participant_count (int, nullable) — cached participant count
 *  - last_message_data (text JSON, nullable) — cached {actor,text,timestamp}
 *  - last_activity (datetime, nullable) — cached last-activity timestamp
 *  - linked_by (string 64, not null)
 *  - linked_at (datetime, not null)
 *
 * Composite unique `(object_uuid, room_token)` so a single Talk room can be
 * linked to multiple OR objects but only once per object.
 *
 * Idempotent: creates the table if missing, otherwise adds any
 * missing Tier-2 columns. Cached fields are best-effort — they're
 * refreshed by TalkLinkService on read (>5min staleness) so a
 * persistent link row alone surfaces a usable sidebar tab even when
 * Talk is briefly unavailable.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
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
 * Tier-2 talk-links table — create-or-extend.
 */
class Version1Date20260525110000 extends SimpleMigrationStep {
	/**
	 * The columns of a newly created table: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const CREATE_COLUMNS = [
		'id'                => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'object_uuid'       => [Types::STRING, ['notnull' => true, 'length' => 36]],
		'register_id'       => [Types::BIGINT, ['notnull' => true, 'unsigned' => true]],
		'schema_id'         => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
		'room_token'        => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'room_id'           => [Types::BIGINT, ['notnull' => false, 'default' => null]],
		'room_name'         => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'room_type'         => [Types::INTEGER, ['notnull' => false, 'default' => null]],
		'subtitle'          => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'participant_count' => [Types::INTEGER, ['notnull' => false, 'default' => null]],
		'last_message_data' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'last_activity'     => [Types::DATETIME, ['notnull' => false, 'default' => null]],
		'linked_by'         => [Types::STRING, ['notnull' => true, 'length' => 64]],
		'linked_at'         => [Types::DATETIME, ['notnull' => true]],
	];

	/**
	 * The columns an older openregister_talk_links table may lack, in the order they are added:
	 * type, options and, for a column that gets one, the name of its index.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>, 2?: string}>
	 */
	private const ADDED_COLUMNS = [
		'schema_id' => [Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null], 'idx_talk_schema'],
		'subtitle' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
		'participant_count' => [Types::INTEGER, ['notnull' => false, 'default' => null]],
		'last_message_data' => [Types::TEXT, ['notnull' => false, 'default' => null]],
		'last_activity' => [Types::DATETIME, ['notnull' => false, 'default' => null]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process
	 * @param Closure $schemaClosure The schema closure
	 * @param array<array-key, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_talk_links') === false) {
			$this->createTalkLinksTable(schema: $schema, output: $output);
		}

		// Run on a table that was just created too: extending is a no-op where every column is there.
		if ($schema->hasTable('openregister_talk_links') === true) {
			$this->extendTalkLinksTable(schema: $schema, output: $output);
		}

		// The same schema object is returned whether or not anything changed.
		return $schema;
	}//end changeSchema()

	/**
	 * Create the openregister_talk_links table at the Tier-2 shape.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function createTalkLinksTable(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->createTable('openregister_talk_links');

		foreach (self::CREATE_COLUMNS as $column => [$type, $options]) {
			$table->addColumn($column, $type, $options);
		}


		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['object_uuid', 'room_token'], 'idx_talk_object_room');
		$table->addIndex(['object_uuid'], 'idx_talk_object');
		$table->addIndex(['room_token'], 'idx_talk_room_token');
		$table->addIndex(['schema_id'], 'idx_talk_schema');

		$output->info('Created openregister_talk_links table (Tier-2 schema)');
	}//end createTalkLinksTable()

	/**
	 * Add any missing Tier-2 columns to an existing talk_links table.
	 *
	 * @param ISchemaWrapper $schema The schema wrapper
	 * @param IOutput $output Migration output
	 *
	 * @return bool True when a column was added.
	 */
	private function extendTalkLinksTable(ISchemaWrapper $schema, IOutput $output): bool {
		$table   = $schema->getTable('openregister_talk_links');
		$missing = self::missingColumns(table: $table);

		foreach ($missing as $column => $spec) {
			$table->addColumn($column, $spec[0], $spec[1]);
			if (isset($spec[2]) === true) {
				$table->addIndex([$column], $spec[2]);
			}

			$output->info('Added ' . $column . ' column to openregister_talk_links');
		}

		return ($missing !== []);
	}//end extendTalkLinksTable()

	/**
	 * The Tier-2 columns the table does not have yet, with their specs.
	 *
	 * @param object $table The talk links table (an ITable or a Doctrine Table).
	 *
	 * @return array<string, array<int, mixed>>
	 */
	private static function missingColumns(object $table): array {
		return array_filter(
			self::ADDED_COLUMNS,
			fn (string $column): bool => $table->hasColumn($column) === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end missingColumns()
}//end class
