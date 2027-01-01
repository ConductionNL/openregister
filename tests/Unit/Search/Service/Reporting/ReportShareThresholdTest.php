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

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportShareThreshold;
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
}//end class
