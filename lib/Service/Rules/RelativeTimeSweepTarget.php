<?php

/**
 * OpenRegister RelativeTimeSweepTarget
 *
 * The schema, organisation and further filters one relative-time sweep selects in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * Where a relative-time sweep looks: one register and schema, one organisation, further filters.
 *
 * One target covers ONE organisation, since a business-unit condition counts
 * in the organisation's calendar; see {@see RelativeTimeSweep}.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */
final readonly class RelativeTimeSweepTarget {
	/**
	 * Constructor.
	 *
	 * @param int|string           $register     The register id.
	 * @param int|string           $schema       The schema id.
	 * @param string|null          $organisation The organisation, or null for objects without one.
	 * @param array<string, mixed> $filters      Further filters (e.g. the state a transition leaves), ANDed.
	 */
	public function __construct(
		public int|string $register,
		public int|string $schema,
		public ?string $organisation,
		public array $filters=[],
	) {
	}//end __construct()
}//end class
