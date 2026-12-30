<?php

/**
 * IntegrationSeamFactories registers the mail seams, the credential store, the source fetcher registry and the flow link service, in that order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Contract\ReplyThreadResolutionInterface;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\Integration\IntegrationSeamFactories;
use OCA\OpenRegister\Service\Sync\SourceFetcherRegistry;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationMailSeams::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkFactory::class)]
final class IntegrationSeamFactoriesTest extends TestCase {

	/**
	 * @var array<string, callable>
	 */
	private array $factories = [];

	private function registerSeams(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $factory): void {
				$this->factories[$name] = $factory;
			}
		);

		(new IntegrationSeamFactories())->registerSeams(context: $context);
	}//end registerSeams()

	public function testEverySeamIsRegisteredInOrder(): void {
		$this->registerSeams();

		$this->assertSame(
			[
				EmailLinkReaderInterface::class,
				ReplyThreadResolutionInterface::class,
				CredentialStore::class,
				SourceFetcherRegistry::class,
				FlowLinkService::class,
			],
			array_keys($this->factories)
		);
	}//end testEverySeamIsRegisteredInOrder()

	public function testTheCredentialStoreIsWhateverTheResolverPicks(): void {
		$this->registerSeams();
		$store    = $this->createMock(CredentialStore::class);
		$resolver = $this->createMock(CredentialStoreResolver::class);
		$resolver->expects($this->once())->method('resolve')->willReturn($store);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(CredentialStoreResolver::class)->willReturn($resolver);

		$this->assertSame($store, ($this->factories[CredentialStore::class])($container));
	}//end testTheCredentialStoreIsWhateverTheResolverPicks()

	public function testTheSourceFetcherRegistryStartsEmpty(): void {
		$this->registerSeams();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[IEventDispatcher::class, $this->createMock(IEventDispatcher::class)],
				[LoggerInterface::class, $this->createMock(LoggerInterface::class)],
			]
		);

		$this->assertInstanceOf(SourceFetcherRegistry::class, ($this->factories[SourceFetcherRegistry::class])($container));
	}//end testTheSourceFetcherRegistryStartsEmpty()
}//end class
