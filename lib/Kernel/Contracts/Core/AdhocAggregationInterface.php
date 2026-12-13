<?php

/**
 * Core port: running an ad-hoc aggregation by register and schema reference.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * What a caller outside Core uses of the aggregation runner.
 *
 * Implemented by Service/Aggregation/AggregationRunner and bound in
 * CoreServiceBindings. AggregationQuery is a plain value object that counts
 * to Kernel.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface AdhocAggregationInterface {

	/**
	 * Run an ad-hoc aggregation by register and schema reference.
	 *
	 * @param string           $registerRef Register slug/uuid/id.
	 * @param string           $schemaRef   Schema slug/uuid/id.
	 * @param AggregationQuery $query       The fully-validated query.
	 * @param bool             $bypassRbac  Internal-system mode: skip the read gate.
	 *
	 * @return array<string, mixed> Result envelope.
	 *
	 * @spec openspec/specs/aggregations-backend-native/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Internal-mode toggle, as on the runner.
	 */
	public function runAdhocByRef(
		string $registerRef,
		string $schemaRef,
		AggregationQuery $query,
		bool $bypassRbac=false,
	): array;
}//end interface
