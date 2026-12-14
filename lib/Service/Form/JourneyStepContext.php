<?php

/**
 * JourneyStepContext: the step of a journey body under review, and the writes it made before the one judged.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * Where a next rule or a write {@see JourneyAuthoringValidator} judges is declared.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final readonly class JourneyStepContext {
	/**
	 * Constructor.
	 *
	 * @param string              $stepId  The step declaring the rule or write.
	 * @param JourneyDefinition   $journey The journey, for the declared step ids.
	 * @param array<string, true> $made    The names of the step's earlier writes.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function __construct(
		public string $stepId,
		public JourneyDefinition $journey,
		public array $made=[],
	) {
	}//end __construct()
}//end class
