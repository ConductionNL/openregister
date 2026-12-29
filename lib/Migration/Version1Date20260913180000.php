<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * People on objects: the contact link table takes a Nextcloud user beside a
 * CardDAV contact, a validity window and a note, and one person may hold
 * several roles on one object.
 *
 * - `user_id` names the user of a user link; `addressbook_id` and
 *   `contact_uri` become nullable because a user has neither. The
 *   `contact_uid` of a user link is `user:<uid>`, so every index and route
 *   keyed on that column keeps working.
 * - `valid_from` / `valid_until` are dates; `note` is free text.
 * - The unique key moves from (object, person) to (object, person, role).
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
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Types;
use OCP\DB\ISchemaWrapper;
use Doctrine\DBAL\Schema\Table;
use OCP\Migration\IOutput;

/**
 * Widens the contact link table to users, validity and several roles per person.
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
 */
class Version1Date20260913180000 extends TargetedMigrationStep {

	/*
	 * NO NATIVE TYPE HINT on the $table parameters below, deliberately.
	 *
	 * ISchemaWrapper hands out `Doctrine\DBAL\Schema\Table` on NC 32-34 and
	 * `OCP\DB\Schema\ITable` on NC 35 — and ITable does not exist at all
	 * before 35 (lib/public/DB/Schema/ITable.php is absent on stable33 and
	 * stable34). A native hint for EITHER type is therefore a TypeError on the
	 * other half of the range this app declares, and it fires during
	 * `occ app:enable` -> Installer::installApp() -> MigrationService::migrate(),
	 * so the app does not install at all rather than failing a test:
	 *
	 *   TypeError: addColumns(): Argument #1 ($table) must be of type
	 *   OCP\DB\Schema\ITable, Doctrine\DBAL\Schema\Table given
	 *
	 * The docblocks name the Doctrine type because that is what psalm resolves
	 * against `nextcloud/ocp: ^34.0`; both objects carry the same
	 * addColumn/addIndex/hasIndex surface these helpers use. Widen the docblock
	 * to a union when this app's ocp dev dependency moves to ^35.
	 */
	/**
	 * The contact link table.
	 */
	private const TABLE = 'openregister_contact_links';

	/**
	 * The unique index this migration retires: one row per (object, person).
	 */
	private const OLD_UNIQUE = 'idx_contact_object_uid_uniq';

	/**
	 * The unique index this migration adds: one row per (object, person, role).
	 */
	private const NEW_UNIQUE = 'idx_contact_obj_uid_role_uniq';

	/**
	 * The index on the user id.
	 */
	private const USER_INDEX = 'idx_contact_user_id';

	/**
	 * The columns to add, each nullable with no default.
	 */
	private const COLUMNS = [
		'user_id' => [Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
		'valid_from' => [Types::DATE_MUTABLE, ['notnull' => false, 'default' => null]],
		'valid_until' => [Types::DATE_MUTABLE, ['notnull' => false, 'default' => null]],
		'note' => [Types::TEXT, ['notnull' => false, 'default' => null]],
	];

	/**
	 * The columns a user link leaves empty.
	 */
	private const RELAXED = ['addressbook_id', 'contact_uri'];

	/**
	 * Add the columns and move the unique key, each step skipped when done.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Returns the schema wrapper.
	 * @param array<string, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema, or null when nothing changed.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable(self::TABLE) === false) {
			return $schema;
		}

		// All three run every time, in this order; the schema is returned whether or not they changed it.
		$table = $schema->getTable(self::TABLE);
		$this->addColumns(table: $table);
		$this->relaxColumns(table: $table);
		$this->moveIndexes(table: $table);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Add the four people-on-objects columns that are still missing.
	 *
	 * @param Table|\OCP\DB\Schema\ITable $table The link table: Doctrine's Table on NC 32-34, ITable on NC 35.
	 *
	 * @return bool Whether anything was added.
	 */
	private function addColumns($table): bool {
		$changed = false;
		foreach (self::COLUMNS as $name => [$type, $options]) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, $type, $options);
			$changed = true;
		}

		return $changed;
	}//end addColumns()

	/**
	 * Make the contact-only columns nullable where they are not yet.
	 *
	 * @param Table|\OCP\DB\Schema\ITable $table The link table: Doctrine's Table on NC 32-34, ITable on NC 35.
	 *
	 * @return bool Whether anything was relaxed.
	 */
	private function relaxColumns($table): bool {
		$changed = false;
		foreach (self::RELAXED as $name) {
			if ($table->hasColumn($name) === false) {
				continue;
			}

			$column = $table->getColumn($name);
			if ($column->getNotnull() === false) {
				continue;
			}

			$column->setNotnull(false);
			$changed = true;
		}

		return $changed;
	}//end relaxColumns()

	/**
	 * Retire the (object, person) unique key for (object, person, role), and index the user id.
	 *
	 * @param Table|\OCP\DB\Schema\ITable $table The link table: Doctrine's Table on NC 32-34, ITable on NC 35.
	 *
	 * @return bool Whether an index changed.
	 */
	private function moveIndexes($table): bool {
		$changed = false;
		if ($table->hasIndex(self::OLD_UNIQUE) === true) {
			$table->dropIndex(self::OLD_UNIQUE);
			$changed = true;
		}

		if ($table->hasIndex(self::NEW_UNIQUE) === false) {
			$table->addUniqueIndex(['object_uuid', 'contact_uid', 'role'], self::NEW_UNIQUE);
			$changed = true;
		}

		// The user index is added whatever happened above; it only joins the result.
		return $this->addUserIndex(table: $table) || $changed;
	}//end moveIndexes()

	/**
	 * Index the user id when it is not indexed yet.
	 *
	 * @param Table|\OCP\DB\Schema\ITable $table The link table: Doctrine's Table on NC 32-34, ITable on NC 35.
	 *
	 * @return bool Whether the index was added.
	 */
	private function addUserIndex($table): bool {
		if ($table->hasIndex(self::USER_INDEX) === true) {
			return false;
		}

		$table->addIndex(['user_id'], self::USER_INDEX);
		return true;
	}//end addUserIndex()
}//end class
