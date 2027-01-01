<?php

/**
 * SurveySubjectTest — the survey, its register and the object it asks about land on the invitation request as given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-002-an-invitation-is-answerable-without-an-account
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use OCA\OpenRegister\Service\Survey\SurveyInvitationRequest;
use OCA\OpenRegister\Service\Survey\SurveySubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SurveySubject::class)]
#[CoversClass(SurveyInvitationRequest::class)]
final class SurveySubjectTest extends TestCase {

	public function testTheSubjectCarriesItsThreeParts(): void {
		$subject = new SurveySubject(register: 'surveys', survey: 's-1', subjectObject: 'case-1');

		self::assertSame(['surveys', 's-1', 'case-1'], [$subject->register, $subject->survey, $subject->subjectObject]);
	}//end testTheSubjectCarriesItsThreeParts()

	public function testTheRequestTakesItsSurveyAndObjectFromTheSubjectAndKeepsTheRest(): void {
		$request = new SurveyInvitationRequest(
			subject: new SurveySubject(register: '7', survey: 's-2', subjectObject: 'case-9'),
			respondent: 'jan@example.org',
			expiresAt: '2027-01-01T00:00:00Z',
			minter: 'flow-owner'
		);

		self::assertSame(
			['7', 's-2', 'case-9', 'jan@example.org', '2027-01-01T00:00:00Z', 'flow-owner'],
			[$request->register, $request->survey, $request->subjectObject, $request->respondent, $request->expiresAt, $request->minter]
		);
	}//end testTheRequestTakesItsSurveyAndObjectFromTheSubjectAndKeepsTheRest()
}//end class
