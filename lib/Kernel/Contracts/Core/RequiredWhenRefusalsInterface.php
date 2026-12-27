<?php
/**
 * RequiredWhenRefusalsInterface: the conditionally required properties a write leaves empty.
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
 * Reads the `x-openregister-required-when` declarations of a schema's properties against a write.
 *
 * The write listener (Processes) asks; Core's RequiredWhenRefusals answers with
 * the declaration value object Core owns, and is bound to this contract in
 * Core's service map.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface RequiredWhenRefusalsInterface {

	/**
	 * The properties whose condition holds for the data while their value is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, keyed by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return array<int, array{property: string, message: string}> One refusal per such property.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusals(array $properties, array $data): array;
}//end interface
