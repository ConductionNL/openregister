<?php

/**
 * Tests who may render a report template: its groups and the organisations it is switched off for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateAudience;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class ReportTemplateAudienceTest extends TestCase {

	/**
	 * @param array<int, string> $groups       The user's groups.
	 * @param string|null        $organisation The user's active organisation.
	 * @param bool               $signedIn     Whether anyone is signed in.
	 */
	private function audience(array $groups, ?string $organisation = 'org-b', bool $signedIn = true): ReportTemplateAudience {
		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);
		$manager = $this->createMock(IGroupManager::class);
		$manager->method('getUserGroupIds')->willReturn($groups);
		$active = $this->createMock(ActiveOrganisationReaderInterface::class);
		$active->method('activeOrganisationUuid')->willReturn($organisation);

		return new ReportTemplateAudience($session, $manager, $active);
	}

	public function testATemplateWithoutAnAudienceIsOpenToEveryone(): void {
		$this->assertTrue($this->audience([])->allows(template: ['sections' => []]));
		$this->assertTrue($this->audience([])->allows(template: ['audience' => []]));
	}

	public function testOnlyTheNamedGroupsMayRender(): void {
		$template = ['audience' => ['groups' => ['controllers']]];

		$this->assertTrue($this->audience(['staff', 'controllers'])->allows(template: $template));
		$this->assertFalse($this->audience(['staff'])->allows(template: $template));
		$this->assertFalse($this->audience(['controllers'], signedIn: false)->allows(template: $template));
	}

	public function testATemplateSwitchedOffForTheActiveOrganisationIsRefusedEvenToTheGroup(): void {
		$template = ['audience' => ['groups' => ['controllers'], 'disabledFor' => ['org-a']]];

		$this->assertFalse($this->audience(['controllers'], organisation: 'org-a')->allows(template: $template));
		$this->assertTrue($this->audience(['controllers'], organisation: 'org-b')->allows(template: $template));
		$this->assertTrue($this->audience(['controllers'], organisation: null)->allows(template: $template));
	}

	public function testAnOrganisationSwitchOffAloneNeedsNoGroup(): void {
		$template = ['audience' => ['disabledFor' => ['org-a']]];

		$this->assertTrue($this->audience([], organisation: 'org-b')->allows(template: $template));
		$this->assertFalse($this->audience([], organisation: 'org-a')->allows(template: $template));
	}

	public function testAssertAllowedRefusesWithAForbiddenError(): void {
		$this->expectException(NotAuthorizedException::class);

		$this->audience([])->assertAllowed(template: ['audience' => ['groups' => ['controllers']]]);
	}

	public function testAMalformedAudienceRefusesInsteadOfOpeningTheTemplate(): void {
		$this->assertFalse($this->audience(['controllers'])->allows(template: ['audience' => ['groups' => 'controllers']]));
		$this->assertFalse($this->audience([])->allows(template: ['audience' => ['disabledFor' => [['x']]]]));
		$this->assertFalse($this->audience([])->allows(template: ['audience' => 'controllers']));
	}

	public function testAnEmptyAudienceListStillMeansNoRestriction(): void {
		$this->assertTrue($this->audience([])->allows(template: ['audience' => ['groups' => [], 'disabledFor' => null]]));
	}
}
