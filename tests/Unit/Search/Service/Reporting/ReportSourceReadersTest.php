<?php

/**
 * ReportSourceReaders hands a section to the reader its source names, and refuses a source nothing reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportHardeningControlsSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportSourceReaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSourceReaders::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ReportSourceReadersTest extends TestCase {

	/**
	 * A total section over the given data source type.
	 *
	 * @param string $type The data source type.
	 *
	 * @return ReportSectionRun
	 */
	private function sectionRun(string $type): ReportSectionRun {
		$template = ['dataSource' => ['type' => $type]];
		$section  = ['type' => 'total'];

		return new ReportSectionRun(
			source: new ReportSectionSource(template: $template, section: $section),
			section: $section,
			period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'),
		);
	}

	public function testOnlyTheAuditTrailAndTheHardeningControlsAreReadHere(): void {
		$sources = new ReportSourceReaders();

		$this->assertTrue($sources->reads(type: 'auditTrail'));
		$this->assertTrue($sources->reads(type: 'hardeningControls'));
		$this->assertFalse($sources->reads(type: 'objects'));
	}

	public function testAHardeningControlsSectionIsReadByTheControlsAndNotTheTrail(): void {
		$controls = $this->createMock(ReportHardeningControlsSource::class);
		$controls->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'Total', 'value' => 3]]]);
		$trail = $this->createMock(ReportAuditTrailCounts::class);
		$trail->expects($this->never())->method('data');

		$data = (new ReportSourceReaders(auditTrail: $trail, hardeningControls: $controls))->data(run: $this->sectionRun(type: 'hardeningControls'));

		$this->assertSame(['groups' => [['key' => 'Total', 'value' => 3]]], $data);
	}

	public function testAnAuditTrailSectionIsReadByTheTrail(): void {
		$trail = $this->createMock(ReportAuditTrailCounts::class);
		$trail->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'update', 'value' => 4]]]);

		$data = (new ReportSourceReaders(auditTrail: $trail))->data(run: $this->sectionRun(type: 'auditTrail'));

		$this->assertSame(['groups' => [['key' => 'update', 'value' => 4]]], $data);
	}

	public function testHardeningControlsWithoutTheirReaderAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('hardening controls');

		(new ReportSourceReaders())->data(run: $this->sectionRun(type: 'hardeningControls'));
	}

	public function testAnAuditTrailWithoutItsReaderIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('audit trail');

		(new ReportSourceReaders())->data(run: $this->sectionRun(type: 'auditTrail'));
	}
}
