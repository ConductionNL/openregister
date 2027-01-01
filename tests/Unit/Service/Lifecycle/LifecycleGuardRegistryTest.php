<?php

/**
 * LifecycleGuardRegistry resolves a guard tag to a guard once and refuses what is not one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Service\Lifecycle\ContainerLookup;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistry;
use OCP\IServerContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\ContainerLookup::class)]
#[UsesTrait(\OCA\OpenRegister\Service\Lifecycle\ResolvesThroughContainers::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistry::class)]
class LifecycleGuardRegistryTest extends TestCase {

	/**
	 * A registry whose app container answers $answer (an object, or a message to throw) and whose server container is empty.
	 *
	 * @param object|string $answer The service, or the message the app container throws.
	 * @param int|null      $calls  How often the app container must be asked, or null for any.
	 *
	 * @return LifecycleGuardRegistry
	 */
	private function registry(object|string $answer, ?int $calls = null): LifecycleGuardRegistry {
		$container = $this->createMock(ContainerInterface::class);
		$get = $container->expects($calls === null ? $this->any() : $this->exactly($calls))->method('get');
		if (is_string($answer) === true) {
			$get->willThrowException(new RuntimeException($answer));
		} else {
			$get->willReturn($answer);
		}

		$server = $this->createMock(IServerContainer::class);
		$server->method('get')->willThrowException(new RuntimeException('not on the server'));

		return new LifecycleGuardRegistry(
			lookup: new ContainerLookup(container: $container, serverContainer: $server, logger: $this->createMock(LoggerInterface::class))
		);
	}//end registry()

	/**
	 * A registered guard is returned, and a second resolve reuses it without asking the container again.
	 *
	 * @return void
	 */
	public function testResolvesAGuardOnce(): void {
		$guard = $this->createMock(LifecycleGuardInterface::class);
		$registry = $this->registry(answer: $guard, calls: 1);

		$this->assertSame($guard, $registry->resolve(tag: 'guard.a'));
		$this->assertSame($guard, $registry->resolve(tag: 'guard.a'));
	}//end testResolvesAGuardOnce()

	/**
	 * A tag that no container knows is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownTagIsNotRegistered(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Lifecycle guard "guard.missing" is not registered.');

		$this->registry(answer: 'no such service')->resolve(tag: 'guard.missing');
	}//end testAnUnknownTagIsNotRegistered()

	/**
	 * A service that is not a guard is refused, naming the interface.
	 *
	 * @return void
	 */
	public function testAServiceThatIsNotAGuardIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Service "guard.other" does not implement ' . LifecycleGuardInterface::class . '.');

		$this->registry(answer: new stdClass())->resolve(tag: 'guard.other');
	}//end testAServiceThatIsNotAGuardIsRefused()
}//end class
