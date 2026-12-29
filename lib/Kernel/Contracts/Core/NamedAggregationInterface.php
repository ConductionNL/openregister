<?php

/**
 * Core port: running a named aggregation declared on a schema.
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

use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use RuntimeException;

/**
 * What a caller outside Core uses of the aggregation runner to run a named aggregation.
 *
 * Implemented by Service/Aggregation/AggregationRunner and bound in
 * CoreServiceBindings. NamedAggregationRef and NamedAggregationOptions are
 * plain value objects that count to Kernel.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface NamedAggregationInterface {

	/**
	 * Run a named aggregation declared on a schema.
	 *
	 * @param NamedAggregationRef          $ref     Register, schema and aggregation name, as the request names them.
	 * @param NamedAggregationOptions|null $options The read-gate mode, parent row and narrowing filter; null runs
	 *                                              gated, without a parent row or extra filter.
	 *
	 * @return array<string, mixed> The result envelope: name, metric, field, value or groups.
	 *
	 * @throws RuntimeException When the schema/aggregation is missing.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	public function run(NamedAggregationRef $ref, ?NamedAggregationOptions $options=null): array;
}//end interface
