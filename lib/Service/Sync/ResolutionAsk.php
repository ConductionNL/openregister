<?php

/**
 * OpenRegister Resolution Ask
 *
 * What a caller asks of one conflict: the action and fields, who asks, and whether it is part of a bulk resolution.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

/**
 * A person's request to resolve one conflict.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class ResolutionAsk {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $request `action`, and `fields` (property => local|harvested) for a merge.
	 * @param string               $userId  The caller, recorded as the resolver.
	 * @param ResolutionScope      $scope   On its own, or one item of a bulk resolution.
	 */
	public function __construct(
		public array $request,
		public string $userId,
		public ResolutionScope $scope=ResolutionScope::Single,
	) {
	}//end __construct()
}//end class
