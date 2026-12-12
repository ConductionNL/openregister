<?php

/**
 * What a duplicate-detection run reads: the objects, the schema they belong to, and the pairs already ruled out.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Bundles the object query path, the schema lookup and the dismissed pairs a run starts from.
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */
final class DedupRunSources {

	/**
	 * Bundle the sources.
	 *
	 * @param ObjectOperationsInterface $objects      Object query path (RBAC + tenant scoped).
	 * @param SchemaLookupInterface     $schemaLookup Resolves a schema inside its register (Core port).
	 * @param DismissedPairStore        $dismissals   Pairs a person has already ruled out.
	 *
	 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly SchemaLookupInterface $schemaLookup,
		public readonly DismissedPairStore $dismissals,
	) {
	}//end __construct()
}//end class
