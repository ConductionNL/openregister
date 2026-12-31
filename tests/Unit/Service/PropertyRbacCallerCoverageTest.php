<?php

/**
 * The property-RBAC caller hands out one reveal recorder per logger and collector, and answers who is an administrator.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PropertyRbacCallerCoverageTest extends TestCase {

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The caller under test.
	 *
	 * @var PropertyRbacCaller
	 */
	private PropertyRbacCaller $caller;

	protected function setUp(): void {
		$this->groups = $this->createMock(IGroupManager::class);
		$this->caller = new PropertyRbacCaller($this->createMock(IUserSession::class), $this->groups);
	}

	public function testTheSameLoggerAndCollectorGetTheSameRecorder(): void {
		$logger  = $this->createMock(LoggerInterface::class);
		$reveals = new RevealCollector();

		$this->assertSame($this->caller->revealRecorder($logger, $reveals), $this->caller->revealRecorder($logger, $reveals));
	}

	public function testANewLoggerGetsANewRecorder(): void {
		$first = $this->caller->revealRecorder($this->createMock(LoggerInterface::class), null);

		$this->assertNotSame($first, $this->caller->revealRecorder($this->createMock(LoggerInterface::class), null));
	}

	public function testANewCollectorGetsANewRecorder(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$first  = $this->caller->revealRecorder($logger, null);

		$this->assertNotSame($first, $this->caller->revealRecorder($logger, new RevealCollector()));
	}

	public function testNobodyIsNotAnAdministrator(): void {
		$this->groups->expects($this->never())->method('isAdmin');

		$this->assertFalse($this->caller->isAdministrator(null));
	}

	public function testAnAdministratorIsRecognisedByTheGroupManager(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin-uid');
		$this->groups->method('isAdmin')->with('admin-uid')->willReturn(true);

		$this->assertTrue($this->caller->isAdministrator($user));
	}

	public function testAnOrdinaryUserIsNotAnAdministrator(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('plain-uid');
		$this->groups->method('isAdmin')->with('plain-uid')->willReturn(false);

		$this->assertFalse($this->caller->isAdministrator($user));
	}
}
