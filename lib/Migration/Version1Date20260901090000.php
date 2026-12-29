<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Give an organisation the four chain-partner fields it did not already have.
 *
 * Version1Date20260831020000 made an organisation able to say it is a tenant
 * somewhere ELSE (`is_local_tenant`, `remote_instance_url`). That settled WHERE
 * a counterparty lives. It did not settle WHO it is.
 *
 * dossiq carried that separately, in its own `partnerOrganization` schema, and
 * folding partners into Organisation would have dropped whatever this table
 * could not hold. Measured against the live table rather than assumed: of that
 * schema's nine properties, `name`, `slug`, `isActive` and `groupId` already
 * map onto columns here, and `oin` ALREADY EXISTS (alongside `tooi`) — the
 * Organisatie-identificatienummer, how a Dutch government body is named across
 * installations, was added before this. Four properties had nowhere to go, and
 * those four are what this migration adds.
 *
 * All four are nullable with NO default. An organisation that is this
 * installation's own tenant has no chain-partner contact address and has never
 * been scored, and writing a zero onto it would read as "scored badly" rather
 * than "not scored".
 *
 * @category  Migration
 * @package   OCA\OpenRegister\Migration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds the chain-partner identity columns to `openregister_organisations`.
 *
 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md
 */
final class Version1Date20260901090000 extends SimpleMigrationStep {

	/**
	 * The table this migration widens.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_organisations';

	/**
	 * The file that holds the columns this migration adds.
	 *
	 * @var string
	 */
	private const COLUMNS_FILE = __DIR__ . '/organisation-chain-partner-columns.json';

	/**
	 * Add the columns when they are absent.
	 *
	 * @param IOutput                   $output        Migration output.
	 * @param Closure(): ISchemaWrapper $schemaClosure The schema closure.
	 * @param array<string, mixed>      $options       Migration options.
	 *
	 * @return ISchemaWrapper The changed schema.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		/* @var ISchemaWrapper $schema The schema wrapper. */
		$schema = $schemaClosure();

		if ($schema->hasTable(self::TABLE) === false) {
			$output->warning(message: 'openregister_organisations is absent; skipping the chain-partner columns');

			return $schema;
		}

		$added = $this->addMissingColumns(table: $schema->getTable(self::TABLE));
		if ($added === []) {
			return $schema;
		}

		$output->info(message: 'openregister_organisations: added ' . implode(', ', $added));

		return $schema;
	}//end changeSchema()

	/**
	 * Add the columns the table does not have yet.
	 *
	 * The columns and their database comments are in organisation-chain-partner-columns.json.
	 *
	 * @param object $table The organisations table.
	 *
	 * @return list<string> The names of the columns added, in order.
	 */
	private function addMissingColumns(object $table): array {
		$added = [];
		foreach ((new MigrationData())->read(file: self::COLUMNS_FILE)['columns'] as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$added[] = $name;
		}

		return $added;
	}//end addMissingColumns()

}//end class
