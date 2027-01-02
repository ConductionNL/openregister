<?php

declare(strict_types=1);

/**
 * The hardeningControls report data source lists and counts the controls in force.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Service\Rbac\AdminGateInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Hardening\ReportHardeningControls;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Service\Hardening\HardeningControl;
use OCA\OpenRegister\Service\Hardening\HardeningControlLabel;
use OCA\OpenRegister\Service\Hardening\HardeningReading;
use OCA\OpenRegister\Service\Hardening\HardeningReportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportHardeningControls::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\FloorRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControl::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlLabel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningReading::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ReportHardeningControlsTest extends TestCase {

	/**
	 * Three controls: two below their floor, one meeting it.
	 *
	 * @return array<int, HardeningControl>
	 */
	private function controls(): array {
		return [
			new HardeningControl(
				label: new HardeningControlLabel(id: 'password.minimumLength', title: 'Minimum password length', category: 'password', source: 'password_policy'),
				reading: new HardeningReading(value: 8, floor: 12, comparator: 'atLeast', unit: 'characters'),
			),
			new HardeningControl(
				label: new HardeningControlLabel(id: 'session.lifetimeSeconds', title: 'Session lifetime', category: 'session', source: 'config'),
				reading: new HardeningReading(value: 3600, floor: 86400, comparator: 'atMost', unit: 'seconds'),
			),
			new HardeningControl(
				label: new HardeningControlLabel(id: 'password.checksBreachDatabase', title: 'Breach check', category: 'password', source: 'password_policy'),
				reading: new HardeningReading(value: null, floor: 1, comparator: 'atLeast', unit: 'flag'),
				note: 'The password policy app is not running.',
			),
		];
	}

	/**
	 * The data source with these controls, read by an administrator or not.
	 *
	 * @param bool $admin Whether the signed-in user is an administrator.
	 *
	 * @return ReportHardeningControls
	 */
	private function source(bool $admin = true): ReportHardeningControls {
		$hardening = $this->createMock(HardeningReportService::class);
		$hardening->method('controls')->willReturn($this->controls());
		$gate = $this->createMock(AdminGateInterface::class);
		$gate->method('isAdmin')->willReturn($admin);

		return new ReportHardeningControls(hardening: $hardening, admin: $gate);
	}

	/**
	 * A section run over a hardeningControls template.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return ReportSectionRun
	 */
	private function sectionRun(array $section): ReportSectionRun {
		$template = ['dataSource' => ['type' => 'hardeningControls']];

		return new ReportSectionRun(
			source: new ReportSectionSource(template: $template, section: $section),
			section: $section,
			period: new ReportPeriod(from: '2026-01-01', to: '2026-12-31'),
		);
	}

	public function testRowsListEveryControlWithTheReportFieldsInCatalogueOrder(): void {
		$data = $this->source()->data(run: $this->sectionRun(section: ['type' => 'rows']));

		$this->assertSame([], $data['groups']);
		$this->assertSame(ReportHardeningControls::ROW_FIELDS, $data['table']['columns']);
		$expected = array_map(
			static fn (HardeningControl $control): array => array_map(
				static fn (string $field): mixed => (array_key_exists($field, $control->jsonSerialize()) === true ? $control->jsonSerialize()[$field] : ''),
				ReportHardeningControls::ROW_FIELDS
			),
			$this->controls()
		);
		$this->assertSame($expected, $data['table']['rows']);
		$this->assertSame(['password.minimumLength', 'session.lifetimeSeconds', 'password.checksBreachDatabase'], array_column($data['table']['rows'], 0));
		$this->assertSame([false, true, false], array_column($data['table']['rows'], 9), 'meetsFloor per control');
		$this->assertSame('The password policy app is not running.', $data['table']['rows'][2][10]);
		$this->assertNull($data['table']['rows'][2][5], 'an unknown value stays null');
	}

	public function testFailingControlsAreCounted(): void {
		$data = $this->source()->data(run: $this->sectionRun(section: ['type' => 'total', 'title' => 'Failing', 'filters' => ['meetsFloor' => false]]));

		$this->assertSame(['groups' => [['key' => 'Failing', 'value' => 2]]], $data);
	}

	public function testRowsFilterOnCategory(): void {
		$data = $this->source()->data(run: $this->sectionRun(section: ['type' => 'rows', 'filters' => ['category' => 'session']]));

		$this->assertSame(['session.lifetimeSeconds'], array_column($data['table']['rows'], 0));
	}

	public function testAnUnknownFilterFieldIsRefusedNamingIt(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`register`');

		$this->source()->data(run: $this->sectionRun(section: ['type' => 'rows', 'filters' => ['register' => 'x']]));
	}

	public function testAGroupedSectionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->source()->data(run: $this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'category']));
	}

	public function testARowsSectionWithAGroupingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`groupBy`');

		$this->source()->data(run: $this->sectionRun(section: ['type' => 'rows', 'groupBy' => 'category']));
	}

	public function testATotalSectionWithAGroupingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`groupBy`');

		$this->source()->data(run: $this->sectionRun(section: ['type' => 'total', 'groupBy' => 'state']));
	}

	public function testOnlyAdministratorsReadTheControls(): void {
		$this->expectException(NotAuthorizedException::class);

		$this->source(admin: false)->data(run: $this->sectionRun(section: ['type' => 'rows']));
	}
}
