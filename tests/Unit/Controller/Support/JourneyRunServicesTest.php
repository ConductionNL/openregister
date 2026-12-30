<?php

/**
 * Unit tests for JourneyRunServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\JourneyRunGuard;
use OCA\OpenRegister\Controller\Support\JourneyRunServices;
use OCA\OpenRegister\Controller\Support\JourneyRunSubject;
use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\JourneyRunGuard::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\JourneyRunServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\JourneyRunSubject::class)]
class JourneyRunServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$runs = $this->double(JourneyRunService::class);
		$userSession = $this->double(IUserSession::class);
		$throttler = $this->double(IThrottler::class);
		$logger = $this->double(LoggerInterface::class);

		$guard = new JourneyRunGuard(
			throttler: $throttler,
			logger: $logger
		);

		$services = new JourneyRunServices(
			run: new JourneyRunSubject(
				runs: $runs,
				userSession: $userSession
			),
			guard: $guard
		);

		$this->assertSame($runs, $services->runs);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($guard, $services->guard);
		$this->assertSame($throttler, $services->guard->throttler);
		$this->assertSame($logger, $services->guard->logger);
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
