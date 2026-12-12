<?php

/**
 * JourneyStepInput: what a filer sends for one step of a run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * The journey and step, the answers so far and the request's reference.
 *
 * The reference is the Idempotency-Key when a step is answered, and the
 * anonymous run's resume token when a run is saved part-way.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */
final readonly class JourneyStepInput {
	/**
	 * Constructor.
	 *
	 * @param string               $journeyId The journey object's uuid.
	 * @param string               $stepId    The step answered or reached.
	 * @param array<string, mixed> $answers   The answers so far, keyed by field name.
	 * @param string|null          $reference The Idempotency-Key (answer) or resume token (save); null when none.
	 */
	public function __construct(
		public string $journeyId,
		public string $stepId,
		public array $answers,
		public ?string $reference=null,
	) {
	}//end __construct()
}//end class
