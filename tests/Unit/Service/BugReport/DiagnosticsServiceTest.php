<?php

/**
 * Tests for DiagnosticsService and ConductionApps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\BugReport
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BugReport;

use OCA\OpenRegister\Service\BugReport\ConductionApps;
use OCA\OpenRegister\Service\BugReport\DiagnosticsService;
use OCP\App\IAppManager;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DiagnosticsService::class)]
#[CoversClass(ConductionApps::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DiagnosticsServiceTest extends TestCase {

	/**
	 * The service on a server running 33.0.1.2 with three enabled apps.
	 *
	 * @return DiagnosticsService The service
	 */
	private function service(): DiagnosticsService {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getEnabledApps')->willReturn(['files', 'pipelinq', 'openregister']);
		$names = ['files' => 'Files', 'pipelinq' => 'Pipelinq', 'openregister' => ['OpenRegister']];
		$apps->method('getAppInfo')->willReturnCallback(static fn (string $id): array => ['name' => $names[$id]]);
		$apps->method('getAppVersion')->willReturnCallback(static fn (string $id): string => $id === 'files' ? '2.0.0' : '1.0.0');
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->with('version', '')->willReturn('33.0.1.2');

		return new DiagnosticsService(appManager: $apps, config: $config);
	}//end service()

	/**
	 * An admin sees every enabled app, sorted by id.
	 *
	 * @return void
	 */
	public function testReportForAnAdminListsEveryEnabledApp(): void {
		$report = $this->service()->report(isAdmin: true);

		$this->assertSame(expected: ['version' => '33.0.1.2'], actual: $report['nextcloud']);
		$this->assertSame(expected: ['files', 'openregister', 'pipelinq'], actual: array_column($report['apps'], 'id'));
		$this->assertSame(expected: ['id' => 'files', 'name' => 'Files', 'version' => '2.0.0'], actual: $report['apps'][0]);
		$this->assertTrue(condition: $report['isAdmin']);
	}//end testReportForAnAdminListsEveryEnabledApp()

	/**
	 * A non-admin sees only the Conduction apps; a non-string name falls back to the id.
	 *
	 * @return void
	 */
	public function testReportForANonAdminListsOnlyConductionApps(): void {
		$report = $this->service()->report(isAdmin: false);

		$this->assertSame(
			expected: [['id' => 'openregister', 'name' => 'openregister', 'version' => '1.0.0'], ['id' => 'pipelinq', 'name' => 'Pipelinq', 'version' => '1.0.0']],
			actual: $report['apps']
		);
		$this->assertFalse(condition: $report['isAdmin']);
	}//end testReportForANonAdminListsOnlyConductionApps()

	/**
	 * The list knows current and old fleet ids and nothing else.
	 *
	 * @return void
	 */
	public function testConductionAppsKnowsCurrentAndOldIds(): void {
		$this->assertContains(needle: 'planninq', haystack: ConductionApps::IDS);
		$this->assertContains(needle: 'openconnector', haystack: ConductionApps::IDS);
		$this->assertNotContains(needle: 'files', haystack: ConductionApps::IDS);
	}//end testConductionAppsKnowsCurrentAndOldIds()
}//end class
