<?php

/**
 * Unit tests for ObjectsSharedWithMeServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectsSharedWithMeServices;
use OCA\OpenRegister\Controller\Support\SharedWithMeCaller;
use OCA\OpenRegister\Controller\Support\SharedWithMeReading;
use OCA\OpenRegister\Controller\Support\SharedWithMeRows;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectsSharedWithMeServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SharedWithMeCaller::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\SharedWithMeReading::class)]
class ObjectsSharedWithMeServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$session = $this->double(IUserSession::class);
		$grants = $this->double(ObjectGrantResolverInterface::class);
		$rows = $this->double(SharedWithMeRows::class);
		$logger = $this->double(LoggerInterface::class);

		$services = new ObjectsSharedWithMeServices(
			caller: new SharedWithMeCaller(
				session: $session,
				grants: $grants
			),
			reading: new SharedWithMeReading(
				rows: $rows,
				logger: $logger
			)
		);

		$this->assertSame($session, $services->session);
		$this->assertSame($grants, $services->grants);
		$this->assertSame($rows, $services->rows);
		$this->assertSame($logger, $services->logger);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
