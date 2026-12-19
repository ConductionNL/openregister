<?php

/**
 * OpenRegister owning-group writer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * Writes the owning group into a record's authorization block, one key, and
 * audits the change. Who may name the group is decided by ObjectOwnershipService
 * before this is called.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnerGroupWriter {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipSources $sources The group directory.
	 * @param OwnershipWriters $writers The authorization writer.
	 * @param OwnershipLog     $log     The grant auditor.
	 */
	public function __construct(
		private readonly OwnershipSources $sources,
		private readonly OwnershipWriters $writers,
		private readonly OwnershipLog $log,
	) {
	}//end __construct()

	/**
	 * Set or clear the owning group of a record, write it, and audit the change.
	 *
	 * The caller is already checked; this refuses only a group that does not exist.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 * @param string|null $group  The group id, or null/'' to remove the owning group.
	 *
	 * @throws InvalidArgumentException When no such group exists.
	 *
	 * @return array<string, mixed> The stored authorization block.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function write(OwnedRecord $record, ?string $group): array {
		$object = $record->object;
		$this->requireKnownGroup(group: $group);

		// Read-modify-write ONE key, exactly as the scope is written: an action
		// override or a scope in the same block must survive this.
		$block = ($object->getAuthorization() ?? []);
		$before = $this->groupNameOf(value: ($block[ObjectScopeResolver::OWNER_GROUP_KEY] ?? null));

		$block = $this->withOwnerGroup(block: $block, group: $group);
		$this->writeAuthorization(record: $record, block: $block);

		$this->log->grantAuditor?->recordOwnerGroup(
			object: $object,
			before: $before,
			after: $this->groupNameOf(value: ($block[ObjectScopeResolver::OWNER_GROUP_KEY] ?? null))
		);

		return $block;
	}//end write()

	/**
	 * Write a record's authorization block to its table and onto the loaded object.
	 *
	 * @param OwnedRecord          $record The record.
	 * @param array<string, mixed> $block  The whole authorization block.
	 *
	 * @return void
	 */
	private function writeAuthorization(OwnedRecord $record, array $block): void {
		$this->writers->authorizationWriter->writeAuthorizationBlock(
			table: new RegisterSchema(register: $record->register, schema: $record->schema),
			assignment: new AuthorizationAssignment(objectUuid: (string)$record->object->getUuid(), block: $block)
		);

		$record->object->setAuthorization($block);
	}//end writeAuthorization()

	/**
	 * Refuse an owning group that does not exist; null or '' clears and passes.
	 *
	 * @param string|null $group The group, or null/'' to clear.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a named group does not exist.
	 */
	private function requireKnownGroup(?string $group): void {
		if ($this->namesAGroup(group: $group) === true && $this->sources->directory->groupManager->groupExists($group) === false) {
			throw new InvalidArgumentException('No such group: ' . $group);
		}
	}//end requireKnownGroup()

	/**
	 * Whether an owning-group argument names a group (rather than clearing it).
	 *
	 * @param string|null $group The argument.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function namesAGroup(?string $group): bool {
		return ($group !== null && $group !== '');
	}//end namesAGroup()

	/**
	 * The authorization block with the owning group set, or removed for null/''.
	 *
	 * @param array<string, mixed> $block The block.
	 * @param string|null $group The group, or null/'' to clear.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function withOwnerGroup(array $block, ?string $group): array {
		if ($this->namesAGroup(group: $group) === false) {
			unset($block[ObjectScopeResolver::OWNER_GROUP_KEY]);
			return $block;
		}

		$block[ObjectScopeResolver::OWNER_GROUP_KEY] = $group;
		return $block;
	}//end withOwnerGroup()

	/**
	 * The group name an authorization block holds, or null for none.
	 *
	 * @param mixed $value The stored `ownerGroup` value.
	 *
	 * @return string|null The group id.
	 */
	private function groupNameOf(mixed $value): ?string {
		if (is_string($value) === true && trim($value) !== '') {
			return trim($value);
		}

		return null;
	}//end groupNameOf()

}//end class
