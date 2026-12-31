<?php

/**
 * Give the notification dedupe state a reminder's sent count and stop reason.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Add `reminder_sent` and `reminder_stopped` to openregister_notification_dedupe.
 *
 * A reminder is a scheduled rule with an anchor, an offset, a repeat and a
 * stop condition (design D-4). Its state lives on the rule's existing dedupe
 * row: the fingerprint holds the anchor value it was armed from, so a moved
 * anchor reads as a changed fingerprint; these two columns hold how many
 * reminders were sent from that anchor and, once it stopped, the condition
 * that stopped it. Idempotent: each column is added only when absent.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
class Version1Date20261114100003 extends TargetedMigrationStep {

	/**
	 * The table.
	 */
	public const TABLE = 'openregister_notification_dedupe';

	/**
	 * The reminder columns, in the order they are added: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const REMINDER_COLUMNS = [
		'reminder_sent' => [Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]],
		'reminder_stopped' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput                 $output        Output for the migration process.
	 * @param Closure                 $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options       Migration options.
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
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
		foreach (self::REMINDER_COLUMNS as $column => [$type, $columnOptions]) {
			if ($table->hasColumn($column) === false) {
				$table->addColumn($column, $type, $columnOptions);
				$output->info('Added ' . $column . ' to ' . self::TABLE . '.');
			}
		}

		return $schema;
	}//end changeTargetedSchema()
}//end class
