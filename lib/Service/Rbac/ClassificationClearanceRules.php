<?php

/**
 * ClassificationClearanceRules: who is cleared for which level of a classification scale.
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
 * The group to level mappings of a scale, the level of a principal no mapping
 * names, and whether an administrator is cleared from the mappings: the part of
 * a {@see ClassificationScale} that says who is cleared, apart from the labels.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: the flag is a named readonly field, the remedy this rule asks for.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-scale-may-bind-administrators-to-their-group-clearance
 */
final readonly class ClassificationClearanceRules {
	/**
	 * Constructor.
	 *
	 * @param array<int, array{group: string, level: string}> $clearances Group to level mappings.
	 * @param string|null                                     $default    The level of a principal no mapping names.
	 * @param bool                                            $bindsAdmin Whether an administrator is cleared from the mappings.
	 */
	public function __construct(
		public array $clearances=[],
		public ?string $default=null,
		public bool $bindsAdmin=false,
	) {
	}//end __construct()
}//end class
