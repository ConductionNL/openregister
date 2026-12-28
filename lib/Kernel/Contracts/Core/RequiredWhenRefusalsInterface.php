<?php
/**
 * RequiredWhenRefusalsInterface: which conditionally required properties a write leaves empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Core owns the `requiredWhen` declaration on a schema property. The write
 * listener (Processes) asks through this port which declared properties the
 * write leaves empty while their condition holds.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface RequiredWhenRefusalsInterface {

	/**
	 * The refusals for one write: every property whose `requiredWhen` holds on the data while its value is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> The refusals, in property order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusalsFor(array $properties, array $data): array;
}//end interface
