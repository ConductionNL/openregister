<?php

/**
 * Migration to create the openregister_calendar_links table.
 *
 * Additive Tier-2 link table for the calendar integration leaf. Coexists
 * with the legacy X-OPENREGISTER-* CalDAV custom properties: reads do a
 * UNION (link-table rows ∪ X-OR-* scan results, deduped by
 * (calendarUri, eventUid)); creates write both shapes; link-existing
 * writes only the link-table row (we may not own the VEVENT).
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Creates the openregister_calendar_links table.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20260524120000 extends SimpleMigrationStep {
	/**
	 * The openregister_calendar_links table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/calendar-links-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_calendar_links') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
		$blueprint->createIn(schema: $schema, tableName: 'openregister_calendar_links');

		$output->info('Created openregister_calendar_links table');

		return $schema;
	}//end changeSchema()
}//end class
