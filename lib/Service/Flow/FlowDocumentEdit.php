<?php

/**
 * A flow document being saved, with the stored document it replaces.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The new document of a flow save and the stored one it changes, judged together.
 *
 * The node-rights guard reads both: editing a powerful flow one could not have
 * built is how a restriction would otherwise be walked round.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */
final class FlowDocumentEdit {

	/**
	 * Hold the two documents.
	 *
	 * @param array<string, mixed>      $document The document being saved (`nodes`, `edges`).
	 * @param array<string, mixed>|null $stored   The stored document being changed, or null on create.
	 */
	public function __construct(
		public readonly array $document,
		public readonly ?array $stored=null,
	) {
	}//end __construct()
}//end class
