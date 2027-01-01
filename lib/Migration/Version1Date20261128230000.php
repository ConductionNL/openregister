<?php

/**
 * Make `database_url` on openregister_sources nullable.
 *
 * The sources table was created for database sources, with `database_url`
 * NOT NULL. A harvest source (a fetcher type such as an app's DCAT feed)
 * reads from its fetcher config and has no database URL, and the entity
 * already holds `?string $databaseUrl = null`. So saving one fails on
 * PostgreSQL and on strict MySQL/MariaDB with a not-null violation, and no
 * harvest feed can be registered on a fresh install. Existing rows keep
 * their value.
 *
 * Idempotent: the column is changed only while it is NOT NULL.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-the-system-must-support-configurable-sync-source-definitions-with-connection-details-authentication-and-scheduling
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Let a source without a database URL be saved.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-the-system-must-support-configurable-sync-source-definitions-with-connection-details-authentication-and-scheduling
 */
class Version1Date20261128230000 extends TargetedMigrationStep {

	/**
	 * The table.
	 */
	private const TABLE = 'openregister_sources';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null The schema, changed or not.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-the-system-must-support-configurable-sync-source-definitions-with-connection-details-authentication-and-scheduling
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		$table = $schema->getTable(self::TABLE);
		if ($table->hasColumn('database_url') === false || $table->getColumn('database_url')->getNotnull() === false) {
			return $schema;
		}

		$table->getColumn('database_url')->setNotnull(false);
		$output->info('Made database_url on '.self::TABLE.' nullable');
		return $schema;
	}//end changeTargetedSchema()
}//end class
