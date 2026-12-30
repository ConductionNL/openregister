<?php

/**
 * SeedActionProviderRegistryTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry}:
 * providers are collected once through the registration event on the first
 * read, keyed by id (a later one with the same id wins), and a failing
 * listener is logged while the providers registered so far stay readable.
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

use OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The lazily collected seed-action providers.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SeedActionProviderRegistryTest extends TestCase {

	/** @var IEventDispatcher&MockObject */
	private IEventDispatcher $dispatcher;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/**
	 * Set up the dispatcher and logger doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A provider with the given id.
	 *
	 * @param string $id The provider id.
	 *
	 * @return SeedActionProviderInterface
	 */
	private function provider(string $id): SeedActionProviderInterface {
		$provider = $this->createStub(SeedActionProviderInterface::class);
		$provider->method('getId')->willReturn($id);
		return $provider;
	}//end provider()

	/**
	 * The event is dispatched once, on the first read, and its providers are kept by id.
	 *
	 * @return void
	 */
	public function testProvidersAreCollectedOnceOnFirstRead(): void {
		$mail  = $this->provider('mail');
		$deck  = $this->provider('deck');
		$calls = 0;
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			function (RegisterSeedActionProvidersEvent $event) use (&$calls, $mail, $deck): void {
				$calls++;
				$event->registerProvider($mail);
				$event->registerProvider($deck);
			}
		);
		$registry = new SeedActionProviderRegistry(dispatcher: $this->dispatcher, logger: $this->logger);

		$this->assertSame(0, $calls);
		$this->assertSame(['mail' => $mail, 'deck' => $deck], $registry->all());
		$this->assertSame($deck, $registry->get('deck'));
		$this->assertNull($registry->get('talk'));
		$this->assertSame(1, $calls);
	}//end testProvidersAreCollectedOnceOnFirstRead()

	/**
	 * A provider registered directly is readable, and a later one with the same id replaces it.
	 *
	 * @return void
	 */
	public function testSameIdReplacesTheEarlierProvider(): void {
		$first  = $this->provider('mail');
		$second = $this->provider('mail');
		$this->dispatcher->expects($this->once())->method('dispatchTyped');
		$registry = new SeedActionProviderRegistry(dispatcher: $this->dispatcher);

		$registry->register($first);
		$this->assertSame($first, $registry->get('mail'));
		$registry->register($second);

		$this->assertSame(['mail' => $second], $registry->all());
	}//end testSameIdReplacesTheEarlierProvider()

	/**
	 * A failing listener is logged once; what was registered before stays and nothing is retried.
	 *
	 * @return void
	 */
	public function testFailingListenerIsLoggedNotThrown(): void {
		$mail = $this->provider('mail');
		$this->dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			function (RegisterSeedActionProvidersEvent $event) use ($mail): void {
				$event->registerProvider($mail);
				throw new RuntimeException('listener broke');
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'[SeedActionProviderRegistry] Failed to collect seed providers: listener broke',
			$this->callback(static fn (array $context): bool => ($context['exception'] ?? null) instanceof RuntimeException)
		);
		$registry = new SeedActionProviderRegistry(dispatcher: $this->dispatcher, logger: $this->logger);

		$this->assertSame(['mail' => $mail], $registry->all());
		$this->assertSame($mail, $registry->get('mail'));
	}//end testFailingListenerIsLoggedNotThrown()

	/**
	 * Without a logger a failing listener is swallowed all the same.
	 *
	 * @return void
	 */
	public function testFailingListenerWithoutLoggerIsSwallowed(): void {
		$this->dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));
		$registry = new SeedActionProviderRegistry(dispatcher: $this->dispatcher);

		$this->assertSame([], $registry->all());
	}//end testFailingListenerWithoutLoggerIsSwallowed()
}//end class
