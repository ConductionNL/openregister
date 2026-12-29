<?php

declare(strict_types=1);

/**
 * Survey records and invitations in a register that lacks part of the survey
 * shape: an invitation to a register without an invitation schema is refused,
 * and an object outside any register has no invitations to count.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/survey-object/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectAccessLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Survey\SurveyInvitationRequest;
use OCA\OpenRegister\Service\Survey\SurveySubject;
use OCA\OpenRegister\Service\Survey\SurveyInvitations;
use OCA\OpenRegister\Service\Survey\SurveyRecords;
use OCA\OpenRegister\Service\Survey\SurveyRules;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCA\OpenRegister\Service\Survey\SurveyPlace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SurveyInvitations::class)]
#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyFatigueConfig::class)]
#[CoversClass(\OCA\OpenRegister\Service\Survey\SurveyInvitationOutlets::class)]
#[UsesClass(SurveyPlace::class)]
#[CoversClass(SurveyRecords::class)]
#[UsesClass(SurveyInvitationRequest::class)]
#[UsesClass(SurveySubject::class)]
#[UsesClass(SurveyRules::class)]
#[UsesClass(ObjectEntity::class)]
final class SurveyMissingTablesTest extends TestCase {

	public function testAnInvitationToARegisterWithoutAnInvitationSchemaIsRefused(): void {
		$records = $this->createMock(SurveyRecords::class);
		$records->method('survey')->willReturn(['id' => 's-1', 'title' => 'KTO']);
		$records->method('tableOf')->willReturn(null);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('saveObject');
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-11-25T10:00:00+00:00'));

		$invitations = new SurveyInvitations(
			records: $records,
			fatigue: new \OCA\OpenRegister\Service\Survey\SurveyFatigueConfig(rules: new SurveyRules(), appConfig: $this->createMock(IAppConfig::class)),
			outlets: new \OCA\OpenRegister\Service\Survey\SurveyInvitationOutlets(objects: $objects, links: $this->createMock(ObjectAccessLinksInterface::class)),
			clock: $clock
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('This register holds no survey invitations.');
		$invitations->invite(
			new SurveyInvitationRequest(subject: new SurveySubject(register: '7', survey: 's-1', subjectObject: 'case-1'), respondent: 'jan@example.org', expiresAt: '2026-12-25T10:00:00+00:00', minter: 'admin')
		);
	}//end testAnInvitationToARegisterWithoutAnInvitationSchemaIsRefused()

	public function testAnObjectOutsideAnyRegisterHasNoInvitations(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method($this->anything());

		$this->assertSame([], (new SurveyRecords($catalog))->invitationsTo(within: new ObjectEntity(), respondent: 'jan@example.org'));
	}//end testAnObjectOutsideAnyRegisterHasNoInvitations()
}//end class
