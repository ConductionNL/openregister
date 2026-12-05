<?php

/**
 * Discovery collects the providers AppHost leaves name, once per app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-mcp-registration-event/specs/mcp-discovery/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\AppHost\LeafMcpProviders;
use OCA\OpenRegister\Kernel\Contracts\AppContainerFinderInterface;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\McpDiscoveryRun;
use OCA\OpenRegister\Mcp\McpProviderDiscovery;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Tests McpProviderDiscovery::collectLeafMcpProviders().
 */
class McpLeafProvidersCollectionTest extends TestCase {

	/**
	 * Start every test with no declared leaf.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		LeafMcpProviders::reset();
	}//end setUp()

	/**
	 * Leave no declaration behind for other tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		LeafMcpProviders::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A provider stub with a fixed app id.
	 *
	 * @param string $appId The app id.
	 *
	 * @return IMcpToolProvider
	 */
	private function provider(string $appId): IMcpToolProvider {
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->method('getAppId')->willReturn($appId);
		$provider->method('getTools')->willReturn([]);

		return $provider;
	}//end provider()

	/**
	 * A discovery run whose finder hands out the given per-app containers.
	 *
	 * @param array<string, ContainerInterface|null> $appContainers App id => that app's container.
	 * @param LoggerInterface|null                   $logger        The logger, or a silent one.
	 *
	 * @return McpDiscoveryRun
	 */
	private function run(array $appContainers, ?LoggerInterface $logger=null): McpDiscoveryRun {
		$finder = $this->createMock(AppContainerFinderInterface::class);
		$finder->method('find')->willReturnCallback(
			static fn (string $appId): ?ContainerInterface => $appContainers[$appId] ?? null
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($finder) {
				if ($id === AppContainerFinderInterface::class) {
					return $finder;
				}

				throw new RuntimeException('No binding for ' . $id);
			}
		);

		return new McpDiscoveryRun(container: $container, logger: $logger ?? $this->createMock(LoggerInterface::class));
	}//end run()

	/**
	 * A container that answers one class with the given value, or throws.
	 *
	 * @param string $class The class id.
	 * @param mixed  $value What get() returns, or a Throwable to throw.
	 *
	 * @return ContainerInterface
	 */
	private function appContainer(string $class, mixed $value): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($class, $value) {
				if ($id === $class && $value instanceof \Throwable === false) {
					return $value;
				}

				throw ($value instanceof \Throwable ? $value : new RuntimeException('No binding for ' . $id));
			}
		);

		return $container;
	}//end appContainer()

	/**
	 * Collect the leaf providers into the run.
	 *
	 * @param McpDiscoveryRun $run The run.
	 *
	 * @return void
	 */
	private function collect(McpDiscoveryRun $run): void {
		$method = new ReflectionMethod(McpProviderDiscovery::class, 'collectLeafMcpProviders');
		$method->setAccessible(true);
		$method->invoke(new McpProviderDiscovery(), $run);
	}//end collect()

	/**
	 * A declared leaf's provider is resolved from that leaf's own container.
	 *
	 * @return void
	 */
	public function testDeclaredLeafProviderReachesTheCatalogue(): void {
		$provider = $this->provider(appId: 'learniq');
		LeafMcpProviders::declare(appId: 'learniq', providerClass: 'OCA\\Learniq\\Mcp\\LearniqToolProvider');
		$run = $this->run(appContainers: ['learniq' => $this->appContainer('OCA\\Learniq\\Mcp\\LearniqToolProvider', $provider)]);

		$this->collect(run: $run);

		$this->assertSame([$provider], $run->providers());
	}//end testDeclaredLeafProviderReachesTheCatalogue()

	/**
	 * A leaf that also announced itself is collected once: the announced one stays.
	 *
	 * @return void
	 */
	public function testAnAppIsCollectedOnce(): void {
		$announced = $this->provider(appId: 'learniq');
		LeafMcpProviders::declare(appId: 'learniq', providerClass: 'OCA\\Learniq\\Mcp\\LearniqToolProvider');
		$run = $this->run(appContainers: ['learniq' => $this->appContainer('OCA\\Learniq\\Mcp\\LearniqToolProvider', $this->provider(appId: 'learniq'))]);
		$run->add(provider: $announced);

		$this->collect(run: $run);

		$this->assertSame([$announced], $run->providers());
	}//end testAnAppIsCollectedOnce()

	/**
	 * A leaf whose provider throws costs its own tools only, and is logged.
	 *
	 * @return void
	 */
	public function testABrokenLeafCostsOnlyItsOwnTools(): void {
		$good = $this->provider(appId: 'buildiq');
		LeafMcpProviders::declare(appId: 'learniq', providerClass: 'OCA\\Learniq\\Mcp\\LearniqToolProvider');
		LeafMcpProviders::declare(appId: 'buildiq', providerClass: 'OCA\\Buildiq\\Mcp\\BuildiqToolProvider');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$run = $this->run(
			appContainers: [
				'learniq' => $this->appContainer('OCA\\Learniq\\Mcp\\LearniqToolProvider', new RuntimeException('broken')),
				'buildiq' => $this->appContainer('OCA\\Buildiq\\Mcp\\BuildiqToolProvider', $good),
			],
			logger: $logger
		);

		$this->collect(run: $run);

		$this->assertSame([$good], $run->providers());
	}//end testABrokenLeafCostsOnlyItsOwnTools()

	/**
	 * Without a declaration nothing is collected, whatever aliases an app registered.
	 *
	 * @return void
	 */
	public function testAnAliasAloneIsNotDiscovered(): void {
		$run = $this->run(
			appContainers: ['petstore' => $this->appContainer('OCA\\OpenRegister\\Mcp\\IMcpToolProvider::petstore', $this->provider(appId: 'petstore'))]
		);

		$this->collect(run: $run);

		$this->assertSame([], $run->providers());
	}//end testAnAliasAloneIsNotDiscovered()
}//end class
