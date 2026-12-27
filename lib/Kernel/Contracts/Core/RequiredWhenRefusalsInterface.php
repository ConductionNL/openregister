<?php
/**
 * RequiredWhenRefusalsInterface: the properties a write leaves empty while their x-openregister-required-when rule holds.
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
 * Reads the conditional-required rules of a schema's properties against a write.
 *
 * Core owns the rule (RequiredWhenDeclaration); other areas ask through this
 * contract, so they do not depend on the declaration class itself.
 */
interface RequiredWhenRefusalsInterface {

	/**
	 * The properties whose rule holds for the data while their value is empty.
	 *
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 * @param array<string, mixed> $data       The values as they will be saved.
	 *
	 * @return list<array{property: string, message: string}> One refusal per such property, in property order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusals(array $properties, array $data): array;
}//end interface
