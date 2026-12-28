<?php

/**
 * What one fired transition hands to item placement: the transition, the items
 * its step produced and the output places its exit claimed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-per-item-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * A fired transition's items and the exits they may travel.
 *
 * @spec openspec/specs/flow-per-item-routing/spec.md
 */
final class ItemFiring {
	/**
	 * Target node id => the branch its items record, for merges.
	 *
	 * @var array<string, string>
	 */
	public array $branches = [];

	/**
	 * Describe the firing.
	 *
	 * @param object        $transition The fired transition.
	 * @param array         $items      What the step produced.
	 * @param array<string> $taken      The output places the exit claimed.
	 *
	 * @spec openspec/specs/flow-per-item-routing/spec.md
	 */
	public function __construct(
		public readonly object $transition,
		public readonly array $items,
		public readonly array $taken,
	) {
	}//end __construct()

	/**
	 * A copy whose items record, on each merge they land on, the branch they
	 * arrive over.
	 *
	 * @param array<string, string> $branches Target node id => branch.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	public function withBranches(array $branches): self {
		$copy = clone $this;
		$copy->branches = $branches;
		return $copy;
	}//end withBranches()
}//end class
