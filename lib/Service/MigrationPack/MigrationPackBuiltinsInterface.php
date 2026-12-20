<?php

/**
 * MigrationPackBuiltinsInterface: one role of MigrationPackServiceInterface.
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
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Exception\PackSlugExistsException;
use OCA\OpenRegister\Kernel\Contracts\Configuration\BuiltinMigrationPacksInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The builtin-packs port, narrowed to MigrationPack: find a pack by slug and seed a builtin one.
 *
 * A role of {@see \OCA\OpenRegister\Service\MigrationPackServiceInterface}, which extends it.
 */
interface MigrationPackBuiltinsInterface extends BuiltinMigrationPacksInterface {

	/**
	 * Find a migration pack by its pack document's own `id` (slug).
	 *
	 * @param string $packSlug The pack document's own `id`.
	 *
	 * @return MigrationPack
	 *
	 * @throws DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[\Override]
	public function findByPackSlug(string $packSlug): MigrationPack;

	/**
	 * Seed a built-in reference pack (no owner).
	 *
	 * Takes the slug off the deleted-built-in list once the row is stored.
	 *
	 * @param array<string, mixed> $definition The pack definition document.
	 *
	 * @return MigrationPack
	 *
	 * @throws InvalidPackDefinitionException When the definition is structurally invalid.
	 * @throws PackSlugExistsException When its slug already exists.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[\Override]
	public function seedBuiltin(array $definition): MigrationPack;
}//end interface
