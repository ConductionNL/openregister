<?php

/**
 * The refusal of survey results withheld for too few answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SurveyResultsController;
use OCA\OpenRegister\Service\Survey\SurveyResultsWithheldException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helper; SurveyResultsControllerTest covers the export route.
 */
class SurveyResultsControllerHelpersTest extends TestCase {

	/**
	 * Withheld results answer 403 with the reason, the withheld flag and the count of answers in.
	 *
	 * @return void
	 */
	public function testWithheldResultsAnswerForbiddenWithTheCount(): void {
		$refusal = (new ReflectionMethod(SurveyResultsController::class, 'withheldRefusal'))->invoke(
			null,
			new SurveyResultsWithheldException(3, 'Fewer than five answers are in.')
		);

		$this->assertSame(Http::STATUS_FORBIDDEN, $refusal->getStatus());
		$this->assertSame(['error' => 'Fewer than five answers are in.', 'withheld' => true, 'count' => 3], $refusal->getData());
	}//end testWithheldResultsAnswerForbiddenWithTheCount()
}//end class
