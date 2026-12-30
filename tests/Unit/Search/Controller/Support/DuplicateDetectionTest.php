<?php

/**
 * Unit tests for DuplicateDetection.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices;
use OCA\OpenRegister\Search\Controller\Support\DuplicateDetection;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The duplicate-detection controller reaches the detection service and the near-duplicate scope through one bundle.
 */
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\DuplicateDetection::class)]
#[CoversClass(\OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope::class)]
class DuplicateDetectionTest extends TestCase {

	/**
	 * Each service is reachable under its own name, the detection pair through the bundle.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$duplicates = $this->createMock(DuplicateDetectionServiceInterface::class);
		$scope      = new NearDuplicateScope($this->createMock(FileScopeInterface::class));
		$dismissals = $this->createMock(DismissedPairStore::class);
		$objects    = $this->createMock(ObjectOperationsInterface::class);
		$session    = new ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), new NullLogger());

		$services = new DuplicateControllerServices(new DuplicateDetection($duplicates, $scope), $dismissals, $objects, $session);

		$this->assertSame($duplicates, $services->detection->duplicates);
		$this->assertSame($scope, $services->detection->nearDuplicates);
		$this->assertSame($dismissals, $services->dismissals);
		$this->assertSame($objects, $services->objectService);
		$this->assertSame($session, $services->session);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * Without a near-duplicate scope the detection bundle answers none.
	 *
	 * @return void
	 */
	public function testTheNearDuplicateScopeIsOptional(): void {
		$this->assertNull((new DuplicateDetection($this->createMock(DuplicateDetectionServiceInterface::class)))->nearDuplicates);
	}//end testTheNearDuplicateScopeIsOptional()
}//end class
