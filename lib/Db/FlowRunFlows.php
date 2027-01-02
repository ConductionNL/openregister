<?php

/**
 * Which flows a run-history read is restricted to.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Which flows a run history read is restricted to: one flow, a set of flows, or both.
 *
 * A null or empty flow id and an empty flow set each mean "no restriction".
 *
 * @spec openspec/specs/flow-run-summary/spec.md
 */
final readonly class FlowRunFlows {
	/**
	 * Constructor.
	 *
	 * @param string|null        $flowId  Restrict to one flow.
	 * @param array<int, string> $flowIds Restrict to any of these flows; empty means no restriction.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-run-summary/spec.md
	 */
	public function __construct(
		public ?string $flowId = null,
		public array $flowIds = [],
	) {
	}//end __construct()
}//end class
