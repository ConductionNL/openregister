<?php

/**
 * The survey carriers SurveyAnswerTable, SurveyAnswerVisit and SurveyInvitationRequest hold exactly what they were built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkInterface;
use OCA\OpenRegister\Service\Survey\SurveyAnswerTable;
use OCA\OpenRegister\Service\Survey\SurveyAnswerVisit;
use OCA\OpenRegister\Service\Survey\SurveyInvitationRequest;
use OCA\OpenRegister\Service\Survey\SurveySubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The survey carriers SurveyAnswerTable, SurveyAnswerVisit and SurveyInvitationRequest hold exactly what they were built with.
 */
#[CoversClass(SurveyAnswerTable::class)]
#[CoversClass(SurveyAnswerVisit::class)]
#[CoversClass(SurveyInvitationRequest::class)]
#[UsesClass(SurveySubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
final class SurveyCarrierValueObjectsTest extends TestCase {
	public function testAnswerTableCarriesTitleColumnsAndRows(): void {
		$table = new SurveyAnswerTable(title: 'Antwoorden', columns: ['q1'], rows: [['ja']]);

		self::assertSame('Antwoorden', $table->title);
		self::assertSame(['q1'], $table->columns);
		self::assertSame([['ja']], $table->rows);
	}

	public function testAnswerVisitCarriesLinkAndInvitation(): void {
		$link       = $this->createMock(AccessLinkInterface::class);
		$invitation = $this->createMock(ObjectEntity::class);

		$visit = new SurveyAnswerVisit(link: $link, invitation: $invitation);

		self::assertSame($link, $visit->link);
		self::assertSame($invitation, $visit->invitation);
	}

	public function testInvitationRequestCarriesEveryPart(): void {
		$request = new SurveyInvitationRequest(
			subject: new SurveySubject(register: 'r', survey: 's', subjectObject: 'o'),
			respondent: 'alice',
			expiresAt: '2027-01-01T00:00:00Z',
			minter: 'bob',
		);

		self::assertSame('r', $request->register);
		self::assertSame('s', $request->survey);
		self::assertSame('o', $request->subjectObject);
		self::assertSame('alice', $request->respondent);
		self::assertSame('2027-01-01T00:00:00Z', $request->expiresAt);
		self::assertSame('bob', $request->minter);
	}
}
