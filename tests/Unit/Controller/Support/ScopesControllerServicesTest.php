<?php

/**
 * ScopesControllerServices tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ScopeReport;
use OCA\OpenRegister\Controller\Support\ScopesControllerServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * The lookups the scopes endpoints read from.
 */
final class ScopesControllerServicesTest extends TestCase {

	/**
	 * The user lookup of the matrix preview is carried when given, and absent otherwise.
	 *
	 * @return void
	 */
	public function testTheUserLookupIsCarriedWhenGiven(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$users = $this->createMock(IUserManager::class);

		$this->assertSame($users, (new ScopesControllerServices($registers, $schemas, $users))->userManager);
		$this->assertNull((new ScopesControllerServices($registers, $schemas))->userManager);
	}//end testTheUserLookupIsCarriedWhenGiven()

	/**
	 * The report is built over the lookups.
	 *
	 * @return void
	 */
	public function testTheReportIsBuilt(): void {
		$services = new ScopesControllerServices($this->createMock(RegisterMapperInterface::class), $this->createMock(SchemaMapperInterface::class));

		$this->assertInstanceOf(ScopeReport::class, $services->scopeReport(permissionHandler: $this->createMock(PermissionHandlerInterface::class)));
	}//end testTheReportIsBuilt()
}//end class
