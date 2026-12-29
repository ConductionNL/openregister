<?php

/**
 * FlowPendingCommit
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * What the caller's commit is about to change, which the walk's own picture
 * does not show yet: the places it puts tokens on, and the stream whose
 * place stops counting because it is parking or ending.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
 */
final class FlowPendingCommit {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $produced The places the commit is about to put tokens on.
	 * @param string|null        $settling A stream whose current place is about to stop counting.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function __construct(
		public readonly array $produced=[],
		public readonly ?string $settling=null,
	) {
	}//end __construct()

	/**
	 * The produced places, as a set.
	 *
	 * @return array<string, true> The places.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-runs-status-must-stay-derivable-from-its-streams-with-no-new-value
	 */
	public function producedPlaces(): array {
		return array_fill_keys(array_map('strval', $this->produced), true);
	}//end producedPlaces()
}//end class
