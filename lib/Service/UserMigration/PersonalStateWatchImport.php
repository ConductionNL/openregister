<?php

/**
 * The watches a user migration brings in, restored against this instance's registers and schemas.
 *
 * Exports, for one user, the saved views they own and the objects they watch
 * (a favourite is a watch). Objects are not exported: a record belongs to the
 * organisation, and a migrator that carried it would be a bulk extraction with
 * an export button (D-1). The export carries a manifest that says what it holds
 * and that objects were not taken (D-2). The import restores what the target
 * can hold and names the rest; it creates no register or schema (D-3).
 *
 * Register and schema references travel as slugs, because ids are local to an
 * instance. A view arrives private: publishing it on the target is the user's
 * own act there.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

/**
 * Restores the watches of an imported personal state: each watch's register
 * and schema are looked up here by slug, and a watch this instance has no
 * address for is reported as skipped.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateWatchImport
{

	/**
	 * Build the watch import.
	 *
	 * @param PersonalStateStores $stores The follows and references the watches are restored through.
	 */
	public function __construct(
		private readonly PersonalStateStores $stores,
	) {
	}//end __construct()

	/**
	 * Restore one watch, or report why not.
	 *
	 * @param array<string, mixed> $data   The watch from the export.
	 * @param ImportTarget         $target The user on this instance and the report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restoreWatch(array $data, ImportTarget $target): void {
		$what = 'watch on object ' . (string)($data['objectUuid'] ?? '');
		$watch = $this->localWatch(data: $data);
		if ($watch === null) {
			$where = 'register "' . ($data['register'] ?? '') . '" with schema "' . ($data['schema'] ?? '') . '"';
			$target->report->skipped(what: $what, reason: 'this instance has no ' . $where);
			return;
		}

		$target->store(what: $what, store: fn (): ?string => $this->restoreFollow(userId: $target->userId, watch: $watch));
	}//end restoreWatch()

	/**
	 * Store a restored watch.
	 *
	 * @param string                                                                 $userId The user on this instance.
	 * @param array{objectUuid: string, register: string, schema: string, notify: bool} $watch  The watch, resolved here.
	 *
	 * @return null Stored; a failure throws.
	 */
	private function restoreFollow(string $userId, array $watch): null {
		$this->stores->follows->restoreFollow(userId: $userId, follow: $watch);
		return null;
	}//end restoreFollow()

	/**
	 * A watch from the export with its register and schema resolved on this instance, or null when it cannot be.
	 *
	 * @param array<string, mixed> $data The watch from the export.
	 *
	 * @return array{objectUuid: string, register: string, schema: string, notify: bool}|null
	 */
	private function localWatch(array $data): ?array {
		$objectUuid = (string)($data['objectUuid'] ?? '');
		$register = $this->stores->references->local(kind: RegisterReferences::REGISTER, reference: (string)($data['register'] ?? ''));
		$schema = $this->stores->references->local(kind: RegisterReferences::SCHEMA, reference: (string)($data['schema'] ?? ''));
		if ($objectUuid === '' || $register === null || $schema === null) {
			return null;
		}

		return [
			'objectUuid' => $objectUuid,
			'register' => $register,
			'schema' => $schema,
			'notify' => (($data['notify'] ?? true) !== false),
		];
	}//end localWatch()
}//end class
