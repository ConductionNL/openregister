<?php

/**
 * The flow tables FlowLocator reads.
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
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow\FlowLookupInterface;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;

/**
 * The flow definition, trigger index and version mappers, bundled for FlowLocator.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowLocatorStores {

	/**
	 * Bundle the mappers.
	 *
	 * @param FlowMapperInterface        $mapper        Reads flow definitions.
	 * @param FlowTriggerMapperInterface $triggerMapper The node-derived trigger index.
	 * @param FlowVersionMapperInterface $versions      Answers whether a fallback-matched flow has a published version.
	 * @param FlowLookupInterface|null   $lookup        Finds flows by uuid and trigger in the store the setting chooses, null for the flow table.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function __construct(
		public readonly FlowMapperInterface $mapper,
		public readonly FlowTriggerMapperInterface $triggerMapper,
		public readonly FlowVersionMapperInterface $versions,
		private readonly ?FlowLookupInterface $lookup = null,
	) {
	}//end __construct()

	/**
	 * Finds flows by uuid and by trigger: the flow objects or the flow table, as FlowLookupSource chooses.
	 *
	 * @return FlowLookupInterface The lookup, the flow table when none was given.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function lookup(): FlowLookupInterface {
		return $this->lookup ?? $this->mapper;
	}//end lookup()

	/**
	 * Resolves a flow reference (a uuid or a slug) against the flow definitions.
	 *
	 * @return FlowReferences The resolver over the flow mapper.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	public function references(): FlowReferences {
		return new FlowReferences(mapper: $this->mapper);
	}//end references()
}//end class
