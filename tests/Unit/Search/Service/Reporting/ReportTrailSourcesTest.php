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
use OCA\OpenRegister\Search\Service\Reporting\ReportHardeningControlsSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSearchTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */
final class ReportTrailSourcesTest extends TestCase {
	/**
	 * A total section over the given trail type.
	 */
	private function sectionRun(string $type): ReportSectionRun {
		$section = ['type' => 'total', 'title' => 'All'];
		return new ReportSectionRun(source: new ReportSectionSource(template: ['dataSource' => ['type' => $type]], section: $section), section: $section, period: new ReportPeriod(from: '2026-03-01', to: '2026-03-31'));
	}

	/**
	 * A search trail counter whose trail counts the given number, for an administrator.
	 */
	private function searchTrail(int $count): ReportSearchTrailCounts {
		$trail = $this->createMock(type: CountableSearchTrailInterface::class);
		$trail->method('count')->willReturn($count);
		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(type: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		return new ReportSearchTrailCounts(trail: $trail, guard: new ReportAdministratorGuard(userSession: $session, groups: $groups), l10n: $l10n);
	}

	public function testASearchTrailSectionIsCountedByTheSearchTrail(): void {
		$audit = $this->createMock(type: ReportAuditTrailCounts::class);
		$audit->expects($this->never())->method('data');

		$data = (new ReportTrailSources(auditTrail: $audit, searchTrail: $this->searchTrail(count: 7)))->data($this->sectionRun(type: 'searchTrail'));

		$this->assertSame(expected: ['groups' => [['key' => 'All', 'value' => 7]]], actual: $data);
	}

	public function testAnAuditTrailSectionIsCountedByTheAuditTrail(): void {
		$audit = $this->createMock(type: ReportAuditTrailCounts::class);
		$audit->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'All', 'value' => 3]]]);

		$data = (new ReportTrailSources(auditTrail: $audit, searchTrail: $this->searchTrail(count: 7)))->data($this->sectionRun(type: 'auditTrail'));

		$this->assertSame(expected: ['groups' => [['key' => 'All', 'value' => 3]]], actual: $data);
	}

	public function testATrailWithoutACounterIsRefusedNamingIt(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'The search trail is not available as a report data source here');
		(new ReportTrailSources())->data($this->sectionRun(type: 'searchTrail'));
	}

	public function testTheAuditTrailWithoutACounterKeepsItsMessage(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'The audit trail is not available as a report data source here');
		(new ReportTrailSources())->data($this->sectionRun(type: 'auditTrail'));
	}

	public function testAHardeningControlsSectionIsReadByTheControlsAndNotTheTrails(): void {
		$controls = $this->createMock(type: ReportHardeningControlsSource::class);
		$controls->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'Total', 'value' => 3]]]);
		$audit = $this->createMock(type: ReportAuditTrailCounts::class);
		$audit->expects($this->never())->method('data');

		$data = (new ReportTrailSources(auditTrail: $audit, searchTrail: $this->searchTrail(count: 7), hardeningControls: $controls))->data($this->sectionRun(type: 'hardeningControls'));

		$this->assertSame(expected: ['groups' => [['key' => 'Total', 'value' => 3]]], actual: $data);
	}

	public function testHardeningControlsWithoutTheirReaderAreRefusedNamingThem(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'The hardening controls are not available as a report data source here');
		(new ReportTrailSources())->data($this->sectionRun(type: 'hardeningControls'));
	}
}
