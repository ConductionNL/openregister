<?php

/**
 * SettingsDomainMapTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDomainMap}:
 * which settings domains a configuration may deploy, and how a payload is
 * projected onto app-config keys (merged sections, cast scalar fields).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Service\ConfigurationDeployment\SettingsDomainMap;
use PHPUnit\Framework\TestCase;

/**
 * Domains and their projection onto app-config keys.
 */
final class SettingsDomainMapTest extends TestCase {

	/**
	 * The nine domains are known; anything else is not.
	 *
	 * @return void
	 */
	public function testDomainsAndKnows(): void {
		$map = new SettingsDomainMap();

		$this->assertSame(
			['llm', 'fileManagement', 'objectManagement', 'retention', 'archival', 'rbac', 'organisation', 'multitenancy', 'settings'],
			$map->domains()
		);
		$this->assertTrue($map->knows(domain: 'rbac'));
		$this->assertFalse($map->knows(domain: 'mail'));
	}//end testDomainsAndKnows()

	/**
	 * A single-key domain merges the whole payload into its key.
	 *
	 * @return void
	 */
	public function testSingleKeyDomainMergesThePayload(): void {
		$payload = ['provider' => 'ollama', 'model' => 'llama3'];

		$this->assertSame([['key' => 'llm', 'value' => $payload, 'merge' => true]], (new SettingsDomainMap())->project(domain: 'llm', payload: $payload));
	}//end testSingleKeyDomainMergesThePayload()

	/**
	 * The settings domain merges whole sections and writes flow and party fields cast to their type.
	 *
	 * @return void
	 */
	public function testSettingsDomainProjectsSectionsAndCastFields(): void {
		$projected = (new SettingsDomainMap())->project(
			domain: 'settings',
			payload: [
				'rbac' => ['enabled' => true],
				'retention' => 'not a section',
				'flow' => ['retentionDays' => 30, 'auditEnabled' => 1, 'killSwitch' => '', 'unknown' => 'x'],
				'party' => ['queryCap' => '250'],
			]
		);

		$this->assertSame(
			[
				['key' => 'rbac', 'value' => ['enabled' => true], 'merge' => true],
				['key' => 'flow_run_retention_days', 'value' => '30', 'merge' => false],
				['key' => 'flow_audit_enabled', 'value' => true, 'merge' => false],
				['key' => 'flow_kill_switch', 'value' => false, 'merge' => false],
				['key' => 'party_query_cap', 'value' => 250, 'merge' => false],
			],
			$projected
		);
	}//end testSettingsDomainProjectsSectionsAndCastFields()

	/**
	 * An unknown domain, or a settings payload without its sections, projects nothing.
	 *
	 * @return void
	 */
	public function testNothingToProject(): void {
		$map = new SettingsDomainMap();

		$this->assertSame([], $map->project(domain: 'mail', payload: ['host' => 'x']));
		$this->assertSame([], $map->project(domain: 'settings', payload: ['other' => []]));
	}//end testNothingToProject()
}//end class
