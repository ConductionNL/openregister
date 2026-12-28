<?php

/**
 * One item of the flow node `openregister.write-file`, as its planning step reads it.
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
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * An item's position, for messages, and its JSON.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class FlowFileItem {

	/**
	 * Constructor.
	 *
	 * @param string               $index The item's position, for messages.
	 * @param array<string, mixed> $json  The item's JSON.
	 */
	public function __construct(
		public readonly string $index,
		public readonly array $json,
	) {
	}//end __construct()
}//end class
