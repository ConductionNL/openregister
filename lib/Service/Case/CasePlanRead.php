<?php

/**
 * A fresh read of a case plan: the plan tree and the anchor object's data.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

/**
 * The plan and the anchor's data one pass of the cascade reads, read together at the start of the pass.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
 */
final class CasePlanRead {

	/**
	 * Constructor.
	 *
	 * @param CasePlanTree         $tree   The plan, freshly read.
	 * @param array<string, mixed> $object The anchor's data.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-stages-nest-and-complete-by-a-written-rule
	 */
	public function __construct(
		public readonly CasePlanTree $tree,
		public readonly array $object,
	) {
	}//end __construct()
}//end class
