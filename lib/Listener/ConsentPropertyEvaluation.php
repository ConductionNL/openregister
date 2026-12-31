<?php
/**
 * Evaluates one consent-shaped property with the acting identity, address and user agent of the write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEnvelopeEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsentPropertyWrite;

/**
 * Takes the write's origin (acting identity, IP, user agent) and delegates the pure
 * append-only check and evidence fill to {@see ConsentEnvelopeEvaluatorInterface}.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
class ConsentPropertyEvaluation {

	/**
	 * Constructor.
	 *
	 * @param ConsentEnvelopeEvaluatorInterface $evaluator Pure property-level evaluator (append-only check + evidence fill), Core's port.
	 * @param ConsentWriteOrigin                $origin    The acting identity, address and user agent of the write.
	 */
	public function __construct(
		private readonly ConsentEnvelopeEvaluatorInterface $evaluator,
		private readonly ConsentWriteOrigin $origin,
	) {
	}//end __construct()

	/**
	 * Evaluate the property a save is on.
	 *
	 * @param ConsentApplyRun $run The save, the property being evaluated and the incoming payload so far
	 *                             (for the value and `subjectProperty` resolution).
	 *
	 * @return array{refused: bool, value: array<int, array<string, mixed>>, message: string|null} The evaluator's answer.
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md#requirement-the-system-must-fill-evidentiary-fields-on-a-new-consent-entry
	 */
	public function evaluate(ConsentApplyRun $run): array {
		$name       = $run->property;
		$annotation = $run->context->properties[$name];
		return $this->evaluator->evaluate(
			write: new ConsentPropertyWrite(
				name: $name,
				annotation: $annotation,
				incoming: ($run->data[$name] ?? []),
				persisted: ($run->context->persisted[$name] ?? [])
			),
			source: $this->origin->source(annotation: $annotation, allData: $run->data)
		);
	}//end evaluate()
}//end class
