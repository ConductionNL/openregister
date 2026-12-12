<?php
/**
 * MappingRunnerInterface: runs a stored mapping over one input.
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
 * Runs a mapping MappingLookupInterface found over one input.
 *
 * The flow `map` node (Processes) reshapes each item through the mapping its
 * step names; Integrations evaluates mappings and binds its service in its own
 * wiring.
 *
 * @spec openspec/specs/flow-mapping/spec.md
 */
interface MappingRunnerInterface {

	/**
	 * Map (transform) one input array with a mapping.
	 *
	 * @param object $mapping The mapping, as MappingLookupInterface returned it.
	 * @param array  $input   The input.
	 *
	 * @return array The output.
	 *
	 * @throws \Exception When the mapping fails or the value is not a mapping.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	public function runMapping(object $mapping, array $input): array;
}//end interface
