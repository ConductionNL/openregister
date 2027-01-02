<?php

/**
 * MultitenancySwitchesTest
 *
 * The admin-override and SaaS-mode switches read the multitenancy config with its defaults.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MultitenancySwitches;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\MagicMapper\MultitenancySwitches
 */
class MultitenancySwitchesTest extends TestCase {

	/**
	 * Config values and the two switches they give.
	 *
	 * @return array<string, array{string, bool, bool}> The config, admin override, SaaS mode.
	 */
	public static function configs(): array {
		return [
			'no config'           => ['', true, false],
			'unreadable json'     => ['{not json', true, false],
			'empty object'        => ['{}', true, false],
			'override off'        => ['{"adminOverride":false}', false, false],
			'saas on'             => ['{"saasMode":true,"adminOverride":true}', true, true],
			'saas truthy string'  => ['{"saasMode":"yes"}', true, false],
		];
	}//end configs()

	/**
	 * Each config gives the expected switches.
	 *
	 * @param string $config        The multitenancy config value.
	 * @param bool   $adminOverride The expected admin-override switch.
	 * @param bool   $saasMode      The expected SaaS-mode switch.
	 *
	 * @return void
	 */
	#[DataProvider('configs')]
	public function testTheSwitchesFollowTheConfig(string $config, bool $adminOverride, bool $saasMode): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')
			->with('openregister', 'multitenancy', '')
			->willReturn($config);

		$switches = new MultitenancySwitches(appConfig: $appConfig);

		self::assertSame($adminOverride, $switches->adminOverrideEnabled());
		self::assertSame($saasMode, $switches->saasModeEnabled());
	}//end testTheSwitchesFollowTheConfig()
}//end class
