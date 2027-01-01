<?php

/**
 * Unit test of the threshold flag on a conditional share section.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportConditionCount;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportShareThreshold;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A group above the threshold read from an app setting is flagged.
 *
 * @spec openspec/changes/report-threshold-flag/specs/rapportage-bi-export/spec.md
 */
class ReportShareThresholdTest extends TestCase {

	/**
	 * An app config holding the given values and a readable list.
	 *
	 * @param array<string, string> $values   Setting values keyed `app.key`.
	 * @param array<int, string>    $readable The readable `app.key` entries.
	 *
	 * @return IAppConfig
	 */
	private function config(array $values, array $readable): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($values, $readable): string {
				if ($app === 'openregister' && $key === ReportShareThreshold::READABLE_SETTING) {
					return json_encode($readable);
				}

				if (($values[$app . '.' . $key] ?? '') === 'typed') {
					throw new AppConfigTypeConflictException('typed setting');
				}

				return ($values[$app . '.' . $key] ?? $default);
			}
		);

		return $config;
	}//end config()

	/**
	 * The section under test.
	 *
	 * @return array<string, mixed>
	 */
	private function section(): array {
		return ['key' => 's', 'type' => 'grouped', 'condition' => 'a = 1', 'groupBy' => 'g', 'conditionalShare' => true, 'threshold' => ['app' => 'dossiq', 'key' => 'late', 'default' => 0.2]];
	}//end section()

	/**
	 * Scenario: A group above the threshold is flagged.
	 *
	 * @return void
	 */
	public function testGroupsAboveTheSettingAreFlaggedAndTheThresholdIsNamed(): void {
		$sut    = new ReportShareThreshold($this->config(['dossiq.late' => '0.3'], ['dossiq.late']));
		$groups = [['key' => 'a', 'conditionalShare' => 0.25], ['key' => 'b', 'conditionalShare' => 0.5], ['key' => 'c', 'conditionalShare' => 0.3]];

		$result = $sut->flag($groups, $this->section());

		$this->assertSame([false, true, false], array_column($result['groups'], 'aboveThreshold'));
		$this->assertSame(['app' => 'dossiq', 'key' => 'late', 'value' => 0.3], $result['threshold']);
	}//end testGroupsAboveTheSettingAreFlaggedAndTheThresholdIsNamed()

	/**
	 * Scenario: No setting, the default applies.
	 *
	 * @return void
	 */
	public function testTheDeclaredDefaultAppliesWithoutASetting(): void {
		$sut    = new ReportShareThreshold($this->config([], ['dossiq.late']));
		$result = $sut->flag([['key' => 'a', 'conditionalShare' => 0.25], ['key' => 'b', 'conditionalShare' => 0.1]], $this->section());

		$this->assertSame([true, false], array_column($result['groups'], 'aboveThreshold'));
		$this->assertSame(0.2, $result['threshold']['value']);
	}//end testTheDeclaredDefaultAppliesWithoutASetting()

	/**
	 * Scenario: A template cannot read another app's secret.
	 *
	 * @return void
	 */
	public function testASettingNotListedAsReadableIsRefusedNamingTheKey(): void {
		$sections = new ReportRowSections($this->createMock(ReportSectionQuery::class), null, new ReportShareThreshold($this->config([], [])));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('dossiq.late is not readable for reports');
		$sections->assertConfig($this->section());
	}//end testASettingNotListedAsReadableIsRefusedNamingTheKey()

	/**
	 * A readable setting passes and a malformed threshold is refused.
	 *
	 * @return void
	 */
	public function testReadableSettingPassesAndMalformedThresholdIsRefused(): void {
		$sut = new ReportShareThreshold($this->config([], ['dossiq.late']));
		$sut->assertConfig($this->section(), 's');
		$this->addToAssertionCount(1);

		$bad = $this->section();
		$bad['threshold']['default'] = 2;
		$this->expectException(InvalidArgumentException::class);
		$sut->assertConfig($bad, 's');
	}//end testReadableSettingPassesAndMalformedThresholdIsRefused()

	/**
	 * A setting that is not a number from 0 to 1, or stored with a typed setter, falls back to the default.
	 *
	 * @return void
	 */
	public function testAnUnusableSettingFallsBackToTheDefault(): void {
		foreach (['abc', '20', '-1', 'typed'] as $stored) {
			$sut    = new ReportShareThreshold($this->config(['dossiq.late' => $stored], ['dossiq.late']));
			$result = $sut->flag([['key' => 'a', 'conditionalShare' => 0.25]], $this->section());

			$this->assertSame(0.2, $result['threshold']['value'], $stored);
			$this->assertSame([true], array_column($result['groups'], 'aboveThreshold'), $stored);
		}
	}//end testAnUnusableSettingFallsBackToTheDefault()

	/**
	 * An empty or malformed allow list refuses every threshold, at save and at render.
	 *
	 * @return void
	 */
	public function testAMalformedAllowListRefusesEveryThreshold(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('not json');
		$sut = new ReportShareThreshold($config);

		$this->expectException(InvalidArgumentException::class);
		$sut->flag([['key' => 'a', 'conditionalShare' => 0.5]], $this->section());
	}//end testAMalformedAllowListRefusesEveryThreshold()

	/**
	 * The render path flags the groups of a section, and names the threshold.
	 *
	 * @return void
	 */
	public function testTheRenderPathFlagsTheGroupsAndNamesTheThreshold(): void {
		$counter = $this->createMock(ReportConditionCount::class);
		$counter->method('groupCounts')->willReturn(['a' => 1, 'b' => 3]);
		$counter->method('groupTotals')->willReturn(['a' => ['count' => 4, 'matching' => 1], 'b' => ['count' => 4, 'matching' => 3]]);
		$runner   = $this->createMock(AggregationRunnerInterface::class);
		$sections = new ReportRowSections(
			new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class))),
			$counter,
			new ReportShareThreshold($this->config(['dossiq.late' => '0.5'], ['dossiq.late']))
		);
		$section = ['type' => 'grouped', 'groupBy' => 'category', 'rows' => ['a', 'b'], 'condition' => 'doneAt <= deadline'] + $this->section();
		$source  = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case'], 'dateField' => 'ingediend'], []);

		$data = $sections->data(
			new ReportReadScope($source, new ReportReadWindow(new ReportPeriod('2026-01-01', '2026-03-31'), new DateTimeImmutable('2026-12-25'))),
			$section
		);

		$this->assertSame([false, true], array_column($data['groups'], 'aboveThreshold'));
		$this->assertSame(['app' => 'dossiq', 'key' => 'late', 'value' => 0.5], $data['threshold']);
	}//end testTheRenderPathFlagsTheGroupsAndNamesTheThreshold()
}//end class
