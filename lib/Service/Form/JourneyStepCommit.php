<?php

/**
 * JourneyStepCommit: one writing step of a run, as JourneyRepeatingCommit commits it.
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
 * The journey and step, the step's writes, the answers, who runs it and the run's reference.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
 */
final readonly class JourneyStepCommit {

	/**
	 * The journey object's uuid.
	 *
	 * @var string
	 */
	public string $journeyId;

	/**
	 * The step answered.
	 *
	 * @var string
	 */
	public string $stepId;

	/**
	 * The answers, keyed by field name.
	 *
	 * @var array<string, mixed>
	 */
	public array $answers;

	/**
	 * The run's draft id, else its Idempotency-Key; null stamps nothing.
	 *
	 * @var string|null
	 */
	public ?string $reference;

	/**
	 * Constructor.
	 *
	 * @param JourneyStepInput           $input     The journey, the step, the answers and the run's reference.
	 * @param list<array<string, mixed>> $writes    The step's writes, in declared order.
	 * @param FormSubmitter              $submitter Who runs it, scoped to the journey, without a draft to leave.
	 */
	public function __construct(
		JourneyStepInput $input,
		public array $writes,
		public FormSubmitter $submitter,
	) {
		$this->journeyId = $input->journeyId;
		$this->stepId    = $input->stepId;
		$this->answers   = $input->answers;
		$this->reference = $input->reference;
	}//end __construct()
}//end class
