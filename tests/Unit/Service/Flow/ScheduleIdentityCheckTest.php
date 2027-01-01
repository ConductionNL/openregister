<?php

/**
 * Unit tests for the schedule identity check.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\ScheduleIdentityCheck;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ScheduleIdentityCheckTest.
 */
class ScheduleIdentityCheckTest extends TestCase {

	/**
	 * The user manager the container hands out.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $userManager;

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The check under test.
	 *
	 * @var ScheduleIdentityCheck
	 */
	private ScheduleIdentityCheck $check;


	/**
	 * Build the check over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->userManager = $this->createMock(IUserManager::class);
		$this->container   = $this->createMock(ContainerInterface::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->check       = new ScheduleIdentityCheck(container: $this->container, logger: $this->logger);
	}//end setUp()


	/**
	 * A schedule that declares no identity is never refused, and the user manager is not read.
	 *
	 * @return void
	 */
	public function testNoDeclaredIdentityIsNeverRefused(): void {
		$this->container->expects(self::never())->method('get');

		self::assertNull($this->check->refusal(runAs: null));
	}//end testNoDeclaredIdentityIsNeverRefused()


	/**
	 * An enabled account may be acted as.
	 *
	 * @return void
	 */
	public function testEnabledAccountIsNotRefused(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$this->container->method('get')->with(IUserManager::class)->willReturn($this->userManager);
		$this->userManager->method('get')->with('alice')->willReturn($user);

		self::assertNull($this->check->refusal(runAs: 'alice'));
	}//end testEnabledAccountIsNotRefused()


	/**
	 * An identity that is no user account is refused, naming the identity.
	 *
	 * @return void
	 */
	public function testMissingAccountIsRefused(): void {
		$this->container->method('get')->willReturn($this->userManager);
		$this->userManager->method('get')->with('ghost')->willReturn(null);

		$refusal = $this->check->refusal(runAs: 'ghost');

		self::assertNotNull($refusal);
		self::assertStringContainsString('"ghost"', $refusal);
		self::assertStringContainsString('no longer a user account', $refusal);
	}//end testMissingAccountIsRefused()


	/**
	 * A disabled account is refused, naming the identity.
	 *
	 * @return void
	 */
	public function testDisabledAccountIsRefused(): void {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(false);
		$this->container->method('get')->willReturn($this->userManager);
		$this->userManager->method('get')->willReturn($user);

		$refusal = $this->check->refusal(runAs: 'bob');

		self::assertNotNull($refusal);
		self::assertStringContainsString('"bob"', $refusal);
		self::assertStringContainsString('disabled account', $refusal);
	}//end testDisabledAccountIsRefused()


	/**
	 * An identity that cannot be checked is refused and logged: the check fails closed.
	 *
	 * @return void
	 */
	public function testUncheckableIdentityFailsClosedAndIsLogged(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('no user manager'));
		$this->logger->expects(self::once())->method('warning');

		$refusal = $this->check->refusal(runAs: 'carol');

		self::assertNotNull($refusal);
		self::assertStringContainsString('"carol"', $refusal);
		self::assertStringContainsString('could not be checked', $refusal);
	}//end testUncheckableIdentityFailsClosedAndIsLogged()
}//end class
