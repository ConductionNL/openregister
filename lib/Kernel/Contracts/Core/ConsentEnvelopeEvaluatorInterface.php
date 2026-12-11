<?php
/**
 * ConsentEnvelopeEvaluatorInterface: the consent envelope evaluator as the consent on-save listener asks it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Consent\ConsentEvidenceSource;
use OCA\OpenRegister\Service\Consent\ConsentPropertyWrite;

/**
 * Judges one consent-shaped property's write append-only and fills the evidence of new entries.
 *
 * The consent on-save listener (Processes) asks it; Core keeps the evaluator and binds
 * it to this contract in its own map. The two values it takes count to Kernel.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
interface ConsentEnvelopeEvaluatorInterface {

	/**
	 * Evaluate one consent-shaped property's write.
	 *
	 * @param ConsentPropertyWrite  $write  The write: the property's name and declaration, the submitted and the stored value.
	 * @param ConsentEvidenceSource $source Who writes and from where, already resolved by the caller.
	 *
	 * @return array{refused: bool, value: array<int, array<string, mixed>>, message: string|null}
	 *     `refused` is true when an existing entry was mutated or dropped: `value` is then the
	 *     normalised-but-unfilled incoming array and `message` names the violation. Otherwise
	 *     `value` is the array to persist (with evidence filled on every newly appended entry)
	 *     and `message` is null.
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md
	 */
	public function evaluate(ConsentPropertyWrite $write, ConsentEvidenceSource $source): array;
}//end interface
