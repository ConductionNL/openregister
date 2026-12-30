<?php

/**
 * Which side of a write a recorded validation verdict turned on.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

/**
 * A write together with the document its validations read.
 *
 * The enforcer records every warning and the first refusal with the side of
 * the write it turned on. Holding the write and its document together lets
 * that answer be asked per entry with only the entry and the declarations.
 *
 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
 */
final class WriteVerdictSide {
	/**
	 * Name the write and its document.
	 *
	 * @param ValidatedWrite       $write    The write, whose schema declares the validations.
	 * @param array<string, mixed> $document The document the validations were evaluated against.
	 */
	public function __construct(
		public readonly ValidatedWrite $write,
		private readonly array $document,
	) {
	}//end __construct()

	/**
	 * Which side of the write a recorded verdict turned on (task 2.3b).
	 *
	 * Null for a check that could not be evaluated: it turned on nothing.
	 *
	 * @param array<string, mixed> $entry    The recorded outcome, naming its validation.
	 * @param array<string, mixed> $declared The schema's declared validations, by name.
	 *
	 * @return string|null `transition`, `after` or `unchanged`; null when unevaluable.
	 *
	 * @spec openspec/changes/rules-compose-read-transitions-and-time/specs/flow-engine/spec.md
	 */
	public function of(array $entry, array $declared): ?string {
		if (($entry['unevaluable'] ?? false) === true) {
			return null;
		}

		$condition = ($declared[(string)($entry['validation'] ?? '')]['condition'] ?? null);

		return (new TransitionDocument())->decidedBy(node: $condition, document: $this->document);
	}//end of()
}//end class
