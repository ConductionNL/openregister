<?php

/**
 * The cross-object and aggregate reference pre-resolvers the rematerialise-calculations command runs before evaluating.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command\Support;

use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolverInterface;
use OCA\OpenRegister\Service\Calculation\ReferenceResolverInterface;

/**
 * The reference pre-resolvers: what a calculation's references and aggregates resolve to.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RematerialisePreResolvers {
	/**
	 * Bundle the pre-resolvers.
	 *
	 * @param ReferenceResolverInterface          $references Cross-object reference pre-resolver.
	 * @param AggregateReferenceResolverInterface $aggregates Aggregate-reference pre-resolver.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		public readonly ReferenceResolverInterface $references,
		public readonly AggregateReferenceResolverInterface $aggregates,
	) {
	}//end __construct()
}//end class
