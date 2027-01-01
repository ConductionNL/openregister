<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The default tables ConfigurationSettingsHandler reads from
 * configuration-settings-defaults.json: the version info fallbacks, the
 * defaults of every JSON settings section, and the flow engine switches.
 */
#[CoversClass(\OCA\OpenRegister\Service\Settings\ConfigurationSettingsHandler::class)]
class ConfigurationSettingsDefaultsFileTest extends TestCase {

	/**
	 * @param string $table The table's key in the JSON file
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults(string $table): array {
		return (new ReflectionMethod(ConfigurationSettingsHandler::class, 'defaults'))->invoke(null, $table);
	}

	/**
	 * @param string $key The section's key
	 *
	 * @return array<string, mixed>
	 */
	private static function sectionDefaults(string $key): array {
		$handler = (new ReflectionClass(ConfigurationSettingsHandler::class))->newInstanceWithoutConstructor();
		return (new ReflectionMethod(ConfigurationSettingsHandler::class, 'sectionDefaults'))->invoke($handler, $key);
	}

	public function testAnAppInfoBlockWithoutVersionInfoFallsBackToTheseValues(): void {
		$this->assertSame(
			[
				'version'     => 'unknown',
				'name'        => 'OpenRegister',
				'description' => '',
				'author'      => 'Conduction',
				'licence'     => 'EUPL-1.2',
			],
			self::defaults('versionInfo')
		);
	}

	public function testRbacAndMultitenancyAreEnabledByDefault(): void {
		$this->assertSame(['rbac', 'multitenancy', 'organisation'], array_keys(self::defaults('sections')));
		$this->assertTrue(self::sectionDefaults('rbac')['enabled']);
		$this->assertSame('public', self::sectionDefaults('rbac')['anonymousGroup']);
		$this->assertSame('viewer', self::sectionDefaults('rbac')['defaultNewUserGroup']);
		$this->assertTrue(self::sectionDefaults('multitenancy')['enabled']);
		$this->assertFalse(self::sectionDefaults('multitenancy')['publishedObjectsBypassMultiTenancy']);
	}

	public function testTheDefaultOrganisationIsUnsetAndCreatedAutomatically(): void {
		$this->assertSame(
			['default_organisation' => null, 'auto_create_default_organisation' => true],
			self::sectionDefaults('organisation')
		);
	}

	public function testTheRetentionSectionIsTheTraitsRetentionPeriodDefaults(): void {
		$constant = (new ReflectionClass(ConfigurationSettingsHandler::class))->getConstant('RETENTION_PERIOD_DEFAULTS');

		$this->assertIsArray($constant);
		$this->assertSame($constant, self::sectionDefaults('retention'));
	}

	public function testTheFlowSwitchesAreOptInAppConfigKeys(): void {
		$this->assertSame(
			[
				'auditEnabled' => ['flow_audit_enabled', false],
				'killSwitch'   => ['flow_kill_switch', false],
			],
			self::defaults('flowSwitches')
		);
	}
}
