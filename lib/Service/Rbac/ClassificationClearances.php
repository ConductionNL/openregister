<?php

/**
 * ClassificationClearances: how a classification scale grants clearance to principals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The clearance half of a schema's `x-openregister-classification` block.
 *
 * The group to level mappings and how an administrator is cleared, as
 * ClearanceResolver reads them. The levels and the comparisons over them stay
 * on ClassificationScale, which builds this from the same block.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
 */
final class ClassificationClearances {

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $mappings      The group to level mappings.
	 * @param string                           $administrator How an administrator is cleared (ClassificationScale::ADMINISTRATORS_*).
	 */
	public function __construct(
		private readonly array $mappings,
		private readonly string $administrator,
	) {
	}//end __construct()

	/**
	 * The group to level mappings.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
	 */
	public function mappings(): array {
		return $this->mappings;
	}//end mappings()

	/**
	 * Whether an administrator resolves their clearance from the group mappings instead of the top level.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
	 */
	public function bindsAdministrators(): bool {
		return $this->administrator === ClassificationScale::ADMINISTRATORS_FROM_GROUPS;
	}//end bindsAdministrators()
}//end class
