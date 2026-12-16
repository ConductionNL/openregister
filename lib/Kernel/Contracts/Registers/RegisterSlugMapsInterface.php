<?php

/**
 * RegisterSlugMapsInterface: one role of RegisterMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Registers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Registers;

/**
 * Translate between register ids and slugs.
 *
 * A role of {@see \OCA\OpenRegister\Db\RegisterMapperInterface}, which extends it.
 */
interface RegisterSlugMapsInterface {

	/**
	 * Get all register ID to slug mappings
	 *
	 * @return array<string,string> Array mapping register IDs to their slugs
	 */
	public function getIdToSlugMap(): array;

	/**
	 * Get all register slug to ID mappings
	 *
	 * @return array<string,string> Array mapping register slugs to their IDs
	 */
	public function getSlugToIdMap(): array;

	/**
	 * Resolve a bounded set of register slugs to their primary-key ids.
	 *
	 * The register twin of {@see SchemaMapper::findIdsBySlugs()}; see that
	 * docblock for why filtered event subscription must not use
	 * {@see getSlugToIdMap()} on the write path.
	 *
	 * @param array<int,string> $slugs Register slugs to resolve.
	 *
	 * @return array<string,array<int,string>> Lower-cased slug => matching ids.
	 *                                         Empty when $slugs is empty.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function findIdsBySlugs(array $slugs): array;
}//end interface
