<?php

/**
 * One level of the payload an object-write step builds for one item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The step's plan, the item's record, and the dotted path of the mapping level being built.
 *
 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
 */
final class ObjectWritePayloadLevel {
	/**
	 * Constructor.
	 *
	 * @param ObjectWritePlan $plan   The step's resolved plan.
	 * @param array           $json   The item's record.
	 * @param string          $prefix The dotted path of this level, '' at the top, for messages.
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function __construct(
		public readonly ObjectWritePlan $plan,
		public readonly array $json,
		public readonly string $prefix='',
	) {
	}//end __construct()

	/**
	 * The dotted path of a key at this level.
	 *
	 * @param int|string $key The mapping key.
	 *
	 * @return string The path, such as `address.street`.
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function pathOf(int|string $key): string {
		return $this->prefix.(string)$key;
	}//end pathOf()

	/**
	 * The level of the mapping nested under a key, for the same plan and item.
	 *
	 * @param int|string $key The mapping key.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/object-write-templates-nested-fields/specs/flow-object-write-node/spec.md
	 */
	public function nested(int|string $key): self {
		return new self(plan: $this->plan, json: $this->json, prefix: $this->pathOf(key: $key).'.');
	}//end nested()
}//end class
