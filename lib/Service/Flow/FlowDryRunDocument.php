<?php

/**
 * FlowDryRunDocument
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The flow document a dry run walks, and the author's pins on the draft.
 *
 * The pins come from the flow row, not the document: the document is the one a
 * live run walks too, and pins must never reach a live run.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */
final class FlowDryRunDocument {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $document The flow document.
	 * @param array<string, mixed> $pins     The author's pinned step output, by step id.
	 */
	public function __construct(
		public readonly array $document,
		public readonly array $pins,
	) {
	}//end __construct()
}//end class
