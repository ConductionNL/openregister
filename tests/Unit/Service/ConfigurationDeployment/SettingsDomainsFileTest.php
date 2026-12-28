<?php

/**
 * The domain address table SettingsDomainMap reads from settings-domains.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDomainMap;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @spec exclude refactor: the domain table moved out of SettingsDomainMap unchanged, no capability of its own
 */
final class SettingsDomainsFileTest extends TestCase {
	/**
	 * The table as the map reads it.
	 *
	 * @return array<string, array<int, array<string, string|null>>>
	 */
	private static function table(): array {
		return (new ReflectionMethod(SettingsDomainMap::class, 'addressTable'))->invoke(null);
	}

	public function testTheFileHoldsTheTableTheMapUsedToDeclare(): void {
		$expected = [
			SettingsDomainMap::DOMAIN_LLM => [['key' => 'llm']],
			SettingsDomainMap::DOMAIN_FILE => [['key' => 'fileManagement']],
			SettingsDomainMap::DOMAIN_OBJECT => [['key' => 'objectManagement']],
			SettingsDomainMap::DOMAIN_RETENTION => [['key' => 'retention']],
			SettingsDomainMap::DOMAIN_ARCHIVAL => [['key' => 'archival']],
			SettingsDomainMap::DOMAIN_RBAC => [['key' => 'rbac']],
			SettingsDomainMap::DOMAIN_ORGANISATION => [['key' => 'organisation']],
			SettingsDomainMap::DOMAIN_MULTITENANCY => [['key' => 'multitenancy']],
			SettingsDomainMap::DOMAIN_SETTINGS => [
				['key' => 'rbac', 'section' => 'rbac'],
				['key' => 'multitenancy', 'section' => 'multitenancy'],
				['key' => 'retention', 'section' => 'retention'],
				['key' => 'flow_run_retention_days', 'section' => 'flow', 'field' => 'retentionDays', 'cast' => 'string'],
				['key' => 'flow_audit_enabled', 'section' => 'flow', 'field' => 'auditEnabled', 'cast' => 'boolean'],
				['key' => 'flow_oversight_enabled', 'section' => 'flow', 'field' => 'oversightEnabled', 'cast' => 'boolean'],
				['key' => 'flow_kill_switch', 'section' => 'flow', 'field' => 'killSwitch', 'cast' => 'boolean'],
				['key' => 'party_query_cap', 'section' => 'party', 'field' => 'queryCap', 'cast' => 'integer'],
			],
		];

		$this->assertSame($expected, self::table());
	}

	public function testEveryDomainConstantHasAnEntry(): void {
		$constants = array_filter(
			(new ReflectionClass(SettingsDomainMap::class))->getConstants(),
			static fn (string $name): bool => str_starts_with($name, 'DOMAIN_'),
			ARRAY_FILTER_USE_KEY
		);

		$this->assertEqualsCanonicalizing(array_values($constants), array_keys(self::table()));
	}

	public function testAFieldEntryAlwaysNamesItsSection(): void {
		foreach (self::table() as $domain => $entries) {
			foreach ($entries as $entry) {
				if (isset($entry['field']) === true) {
					$this->assertArrayHasKey('section', $entry, $domain . ' ' . $entry['key'] . ' has a field without a section');
				}
			}
		}
	}
}
