<?php

/**
 * JourneyRunLookup: which saved run of a journey a filer resumes.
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
 * The journey, the run named (or none for the newest) and the anonymous run's resume token.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
 */
final readonly class JourneyRunLookup {
	/**
	 * Constructor.
	 *
	 * @param string      $journeyId The journey object's uuid.
	 * @param string|null $runId     The run (its draft's uuid), or null for the newest.
	 * @param string|null $token     The anonymous run's resume token.
	 */
	public function __construct(
		public string $journeyId,
		public ?string $runId=null,
		public ?string $token=null,
	) {
	}//end __construct()
}//end class
