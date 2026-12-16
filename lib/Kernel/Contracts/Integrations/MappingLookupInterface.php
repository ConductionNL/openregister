<?php
/**
 * MappingLookupInterface: finds a stored mapping by its id, uuid, slug or reference.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Finds the stored mappings a caller names.
 *
 * The flow `map` node (Processes) resolves the mapping a flow step names;
 * Integrations keeps the mappings and binds its mapper in its own map. The
 * mapping comes back as the opaque value MappingRunnerInterface runs.
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */
interface MappingLookupInterface {

	/**
	 * The mapping with this numeric id, or (for a non-numeric string) this uuid or slug.
	 *
	 * @param int|string $id The id, uuid or slug.
	 *
	 * @return object The mapping.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no mapping matches.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function find(int|string $id): object;

	/**
	 * The mappings whose `reference` column matches.
	 *
	 * @param string $reference The reference.
	 *
	 * @return array<int, object> The matching mappings.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function findByRef(string $reference): array;
}//end interface
