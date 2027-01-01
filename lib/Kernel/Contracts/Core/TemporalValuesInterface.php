<?php
/**
 * TemporalValuesInterface: today's values of a schema's temporal calculations, as a render asks them.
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
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The current values of the temporal calculations of one object, as the object render (Core) asks
 * them. The area that owns the calculation language binds the implementation in its own wiring.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
 */
interface TemporalValuesInterface {

	/**
	 * Today's value of every temporal calculation that needs only the object and that the payload carries.
	 *
	 * @param array<int|string, mixed> $declared The schema's `x-openregister-calculations` by name.
	 * @param array<string, mixed>     $payload  The object's data, with `@self`.
	 *
	 * @return array<string, mixed> The values by name.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function currentValues(array $declared, array $payload): array;
}//end interface
