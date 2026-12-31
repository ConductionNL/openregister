<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

use Closure;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Notifications\NotificationsWiring;
use OCA\OpenRegister\Notifications\Search\TimelineEntriesProvider;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachLedger;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder;
use OCA\OpenRegister\Notifications\Service\ObjectTimeline;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCA\OpenRegister\Notifications\Service\WebPush\HexIconService;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the notifications component's wiring: every binding names an interface
 * its target implements, every binding becomes a container alias, the three
 * hand-built services are registered (the reach recorder shared), their
 * factories build them from the container, and the timeline search provider
 * is registered.
 */
final class NotificationsWiringTest extends TestCase {

	/** @var array<string, array{factory: Closure, shared: bool}> */
	private array $services = [];

	/** @var array<string, string> */
	private array $aliases = [];

	/** @var list<string> */
	private array $providers = [];

	protected function setUp(): void {
		// Aliases go to the registration context only while no container is bound.
		(new DirectServiceAliases())->bind(container: null);

		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory, bool $shared = true): void {
				$this->services[$name] = ['factory' => Closure::fromCallable($factory), 'shared' => $shared];
			}
		);
		$context->method('registerServiceAlias')->willReturnCallback(
			function (string $alias, string $target): void {
				$this->aliases[$alias] = $target;
			}
		);
		$context->method('registerSearchProvider')->willReturnCallback(
			function (string $class): void {
				$this->providers[] = $class;
			}
		);

		NotificationsWiring::register(context: $context);
	}

	public function testEveryBindingNamesAnInterfaceItsTargetImplements(): void {
		$this->assertNotEmpty(NotificationsWiring::bindings());

		foreach (NotificationsWiring::bindings() as $interface => $target) {
			$this->assertTrue(interface_exists($interface), $interface.' is an interface');
			$this->assertTrue(class_exists($target), $target.' is a class');
			$this->assertContains($interface, class_implements($target), $target.' implements '.$interface);
		}
	}

	public function testEveryBindingBecomesAnAlias(): void {
		$this->assertSame(NotificationsWiring::bindings(), $this->aliases);
	}

	public function testTheHandBuiltServicesAreRegisteredAndTheRecorderIsShared(): void {
		$this->assertSame(
			[HexIconService::class, ObjectTimeline::class, RuleReachRecorder::class],
			array_keys($this->services)
		);
		$this->assertTrue($this->services[RuleReachRecorder::class]['shared']);
	}

	public function testTheTimelineEntriesAreASearchProvider(): void {
		$this->assertSame([TimelineEntriesProvider::class], $this->providers);
	}

	public function testTheFactoriesBuildTheirServicesFromTheContainer(): void {
		$appData    = $this->createMock(IAppData::class);
		$appDataFor = $this->createMock(IAppDataFactory::class);
		$appDataFor->expects($this->once())->method('get')->with('openregister')->willReturn($appData);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				IAppManager::class                        => $this->createMock(IAppManager::class),
				IAppDataFactory::class                    => $appDataFor,
				LoggerInterface::class                    => $this->createMock(LoggerInterface::class),
				TimelineVisibilityServiceInterface::class => $this->createMock(TimelineVisibilityServiceInterface::class),
				RuleReachLedger::class                    => $this->createMock(RuleReachLedger::class),
			}
		);

		$this->assertInstanceOf(HexIconService::class, ($this->services[HexIconService::class]['factory'])($container));
		$this->assertInstanceOf(ObjectTimeline::class, ($this->services[ObjectTimeline::class]['factory'])($container));
		$this->assertInstanceOf(RuleReachRecorder::class, ($this->services[RuleReachRecorder::class]['factory'])($container));
	}
}
