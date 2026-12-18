<?php

/**
 * MigrationPackWriterInterface: one role of MigrationPackServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\MigrationPack
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\MigrationPack;

use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\BuiltinPackSlugLockedException;
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Exception\PackChangedException;
use OCA\OpenRegister\Exception\PackSlugExistsException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Write migration packs: create, revise, update and delete.
 *
 * A role of {@see \OCA\OpenRegister\Service\MigrationPackServiceInterface}, which extends it.
 */
interface MigrationPackWriterInterface {

	/**
	 * Create a migration pack from a definition document.
	 *
	 * A pack created under the slug of a deleted built-in pack is built-in
	 * again, so its slug stays locked. Seeding a built-in pack (`$builtin`)
	 * takes its slug off the deleted list once the row is stored: the pack is
	 * built-in again by its own flag.
	 *
	 * @param array<string, mixed> $definition The pack definition document (the JSON body).
	 * @param string|null          $ownerUid   The creating admin's uid.
	 *
	 * @return MigrationPack
	 *
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 * @throws PackSlugExistsException When its slug already exists.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	public function create(array $definition, ?string $ownerUid = null): MigrationPack;

	/**
	 * Update an existing migration pack's definition.
	 *
	 * The slug of a built-in pack cannot change: the app that seeded it finds
	 * it again by that slug. A pack renamed to the slug of a deleted built-in
	 * pack becomes built-in.
	 *
	 * With `$expectedUpdatedAt`, the update is refused when the stored pack
	 * was saved at another time, to the second: someone saved it after the
	 * caller read it. Without it, the update overwrites what is stored. It is
	 * a Unix time, so the comparison does not depend on the offset the caller
	 * wrote the time in.
	 *
	 * @param int          $id       The migration pack id.
	 * @param PackRevision $revision The replacement definition and the `updatedAt` the caller read.
	 *
	 * @return MigrationPack
	 *
	 * @throws DoesNotExistException When no row matches.
	 * @throws PackChangedException When the pack was saved at another time than `$expectedUpdatedAt`.
	 * @throws BuiltinPackSlugLockedException When the definition renames a built-in pack.
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 * @throws PackSlugExistsException When its slug collides with a different pack.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#the-system-must-validate-migration-pack-definitions-structurally-before-storing-them
	 */
	public function revise(int $id, PackRevision $revision): MigrationPack;

	/**
	 * Overwrite an existing migration pack's definition, without a check on when it was saved.
	 *
	 * @param int                  $id         The migration pack id.
	 * @param array<string, mixed> $definition The replacement pack definition document.
	 *
	 * @return MigrationPack
	 *
	 * @throws DoesNotExistException When no row matches.
	 * @throws BuiltinPackSlugLockedException When the definition renames a built-in pack.
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 * @throws PackSlugExistsException When its slug collides with a different pack.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#the-system-must-validate-migration-pack-definitions-structurally-before-storing-them
	 */
	public function update(int $id, array $definition): MigrationPack;

	/**
	 * Delete a migration pack.
	 *
	 * The slug of a deleted built-in pack is remembered, so a pack created
	 * or imported under it later keeps the slug lock. It is remembered before
	 * the row goes: if remembering fails, the pack is still there and still
	 * built-in, so the lock never opens.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return MigrationPack The deleted pack, so the caller can name it.
	 *
	 * @throws DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	public function delete(int $id): MigrationPack;
}//end interface
