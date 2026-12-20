<?php

/**
 * OpenRegister JourneyWriteReferences
 *
 * The author-time checks of a journey write's `{ "$write": "<as>" }` values:
 * references to the id of an earlier write of the same step.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * Judges the `{ "$write": "<as>" }` references in a write's fixed mapping.
 *
 * A fixed `{ "$write": "<as>" }` value is the id of an earlier write of the
 * same step, filled in at submit (FormWriteReferences). Split out of
 * {@see JourneyAuthoringValidator}: the write is judged with each reference
 * replaced by a placeholder id, and a reference to a write the step does not
 * make before it is refused.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyWriteReferences {

	/**
	 * Finding code: a `{ "$write": "<as>" }` value naming no earlier write of the step.
	 *
	 * @var string
	 */
	public const WRITE_REFERENCE = 'write-reference-unknown';

	/**
	 * What an earlier write's id is judged as: a reference is filled with a uuid at submit.
	 *
	 * @var string
	 */
	public const PENDING_ID = '00000000-0000-4000-8000-000000000000';

	/**
	 * Wire the check.
	 *
	 * @param IL10N $l10n Translates findings.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The write with each fixed `{ "$write": "<as>" }` value replaced by a placeholder id, and a finding per unknown name.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step declaring it, and the names of its earlier writes.
	 *
	 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} The write to judge, and the findings.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function judgedAsIds(array $write, JourneyStepContext $step): array {
		$fixed = (($write['mapping'] ?? [])['fixed'] ?? null);
		if (is_array($fixed) === false) {
			return [$write, []];
		}

		$findings = [];
		foreach ($fixed as $property => $value) {
			if ($this->isWriteReference(value: $value) === true) {
				$reference = ['property' => (string)$property, 'name' => $value['$write']];
				$findings  = array_merge($findings, $this->unknownReferenceFindings(reference: $reference, step: $step));
				$fixed[$property] = self::PENDING_ID;
			}
		}

		$write['mapping']['fixed'] = $fixed;

		return [$write, $findings];
	}//end judgedAsIds()

	/**
	 * The finding of a reference to a write the step does not make before it, or none.
	 *
	 * @param array{property: string, name: string} $reference The property the reference fills, and the referenced write's name.
	 * @param JourneyStepContext                    $step      The step declaring it, and the names of its earlier writes.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function unknownReferenceFindings(array $reference, JourneyStepContext $step): array {
		if (isset($step->made[$reference['name']]) === true) {
			return [];
		}

		$message = $this->l10n->t(
			'Step %1$s fills %2$s with the id of write %3$s, which the step does not make before it.',
			[$step->stepId, $reference['property'], $reference['name']]
		);

		return [['step' => $step->stepId, 'property' => $reference['property'], 'code' => self::WRITE_REFERENCE, 'message' => $message]];
	}//end unknownReferenceFindings()

	/**
	 * Whether a fixed value is a `{ "$write": "<as>" }` reference to an earlier write.
	 *
	 * @param mixed $value The fixed value.
	 *
	 * @return bool True when it is.
	 */
	private function isWriteReference(mixed $value): bool {
		return is_array($value) === true && count($value) === 1 && is_string($value['$write'] ?? null) === true;
	}//end isWriteReference()
}//end class
