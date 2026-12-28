<?php

/**
 * Timeline entries become records, with kinds, references and canned text.
 *
 * Creates the five tables this capability rests on:
 *
 *  - openregister_timeline_entries: one row per timeline entry. The entry text
 *    itself still lives in the Nextcloud comment that backs a note; this row
 *    is the entry's RECORD and its INDEX, carrying the stable uuid, the object
 *    it hangs on, its kind and declared fields, its author, its visibility,
 *    the pin, the follow-up state, the raw inbound source and the detected
 *    language. Search reads this table, which is why the message is copied
 *    onto it (D-1).
 *  - openregister_timeline_kinds: an administered entry kind and the
 *    properties entries of that kind carry (D-2).
 *  - openregister_reference_patterns: an administered short-code pattern and
 *    the target it resolves to (D-6).
 *  - openregister_entry_references: one recorded reference, readable from both
 *    ends, rewritten whenever the text that produced it is rewritten (D-6).
 *  - openregister_text_blocks: an administered canned text block, scoped to a
 *    register, a schema or a group.
 *
 * Idempotent: each table is created only when absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Create the timeline entry record, kind, reference and text block tables.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class Version1Date20260915120000 extends TargetedMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables it creates, in creation order: each with its
	 * columns (name => [type, options]) and its indexes (name => [columns, unique]), and a `comments` map that
	 * explains the columns and indexes whose purpose is not obvious. Every table's primary key is `id`.
	 */
	private const TABLES_FILE = __DIR__ . '/timeline-tables.json';

	/**
	 * Change the database schema: create each table of TABLES_FILE that is missing.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// The entry record, kind, reference pattern, entry reference and text block tables, each only when missing.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$output->info('Created ' . $tableName . ' table');
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
