<?php

/**
 * Tests for the trail data sources of a report section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\CountableSearchTrailInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAdministratorGuard;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSearchTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */
final class ReportTrailSourcesTest extends TestCase {
	/**
	 * A total section over the given trail type.
	 */
	private function sectionRun(string $type): ReportSectionRun {
		$section = ['type' => 'total', 'title' => 'All'];
		return new ReportSectionRun(new ReportSectionSource(['dataSource' => ['type' => $type]], $section), $section, new ReportPeriod('2026-03-01', '2026-03-31'));
	}

	/**
	 * A search trail counter whose trail counts the given number, for an administrator.
	 */
	private function searchTrail(int $count): ReportSearchTrailCounts {
		$trail = $this->createMock(CountableSearchTrailInterface::class);
		$trail->method('count')->willReturn($count);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		return new ReportSearchTrailCounts($trail, new ReportAdministratorGuard($session, $groups));
	}

	public function testASearchTrailSectionIsCountedByTheSearchTrail(): void {
		$audit = $this->createMock(ReportAuditTrailCounts::class);
		$audit->expects($this->never())->method('data');

		$data = (new ReportTrailSources(auditTrail: $audit, searchTrail: $this->searchTrail(7)))->data($this->sectionRun('searchTrail'));

		$this->assertSame(['groups' => [['key' => 'All', 'value' => 7]]], $data);
	}

	public function testAnAuditTrailSectionIsCountedByTheAuditTrail(): void {
		$audit = $this->createMock(ReportAuditTrailCounts::class);
		$audit->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'All', 'value' => 3]]]);

		$data = (new ReportTrailSources(auditTrail: $audit, searchTrail: $this->searchTrail(7)))->data($this->sectionRun('auditTrail'));

		$this->assertSame(['groups' => [['key' => 'All', 'value' => 3]]], $data);
	}

	public function testATrailWithoutACounterIsRefusedNamingIt(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The search trail is not available as a report data source here');
		(new ReportTrailSources())->data($this->sectionRun('searchTrail'));
	}

	public function testTheAuditTrailWithoutACounterKeepsItsMessage(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The audit trail is not available as a report data source here');
		(new ReportTrailSources())->data($this->sectionRun('auditTrail'));
	}
}
