<?php

/**
 * BuiltinMigrationPacksInterface: what callers outside Configuration ask of the migration packs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Configuration;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;

/**
 * Looking up and seeding a built-in reference migration pack, as the repair
 * step that seeds the shipped packs uses it. Only the methods it calls; the
 * migration pack service implements it.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
interface BuiltinMigrationPacksInterface {

	/**
	 * Find a migration pack by its pack document's own `id` (slug).
	 *
	 * @param string $packSlug The pack document's own `id`.
	 *
	 * @return Entity The stored pack.
	 *
	 * @throws DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	public function findByPackSlug(string $packSlug): Entity;

	/**
	 * Seed a built-in reference pack (no owner).
	 *
	 * @param array<string, mixed> $definition The pack definition document.
	 *
	 * @return Entity The stored pack.
	 *
	 * @throws \Exception When the definition is invalid or its slug already exists.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	public function seedBuiltin(array $definition): Entity;
}//end interface
