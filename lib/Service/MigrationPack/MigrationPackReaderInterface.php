<?php

/**
 * MigrationPackReaderInterface: one role of MigrationPackServiceInterface.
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
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Find migration packs: every pack, or one by id.
 *
 * A role of {@see \OCA\OpenRegister\Service\MigrationPackServiceInterface}, which extends it.
 */
interface MigrationPackReaderInterface {

	/**
	 * List every stored migration pack.
	 *
	 * @return MigrationPack[]
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	public function findAll(): array;

	/**
	 * Find a migration pack by its numeric id.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return MigrationPack
	 *
	 * @throws DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	public function find(int $id): MigrationPack;
}//end interface
