<?php

/**
 * The app provider loaders of the integration registry: an app installs a
 * loader instead of adding its providers at boot; the loader runs once, on the
 * first read, after the built-ins and the providers added directly and before
 * the leaves; a loader installed after a read runs at once; a throwing loader
 * is logged and costs only its own providers.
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
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class IntegrationRegistryProviderLoaderTest extends TestCase {

	private function provider(string $id): IntegrationProvider {
		$provider = $this->createMock(IntegrationProvider::class);
		$provider->method('getId')->willReturn($id);
		$provider->method('getStorageStrategy')->willReturn('link-table');
		return $provider;
	}//end provider()

	/**
	 * The ids the registry lists, in order.
	 *
	 * @param IntegrationRegistry $registry The registry.
	 *
	 * @return array<int, string>
	 */
	private static function ids(IntegrationRegistry $registry): array {
		return array_map(static fn (IntegrationProvider $provider): string => $provider->getId(), $registry->list());
	}//end ids()

	public function testALoaderDoesNotRunUntilTheRegistryIsRead(): void {
		$registry = new IntegrationRegistry($this->createMock(LoggerInterface::class));
		$runs = 0;
		$registry->addProviderLoader(
			function () use ($registry, &$runs): void {
				$runs++;
				$registry->addProvider($this->provider('s3'));
			}
		);
		$registry->addProvider($this->provider('direct'));

		$this->assertSame(0, $runs);
		$this->assertSame(['direct', 's3'], $registry->listIds());
		$this->assertTrue($registry->isValidIntegrationId('s3'));
		$this->assertNotNull($registry->get('s3'));
		$this->assertCount(2, $registry->list());
		$this->assertSame(1, $runs);
	}//end testALoaderDoesNotRunUntilTheRegistryIsRead()

	public function testLoadersRunAfterTheBuiltinsInOrderAndBeforeTheLeaves(): void {
		$registry = new IntegrationRegistry($this->createMock(LoggerInterface::class));
		$registry->setLeafLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('leaf'));
			}
		);
		$registry->addProviderLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('first-app'));
			}
		);
		$registry->addProviderLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('second-app'));
			}
		);
		$registry->setBuiltinLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('files'));
			}
		);
		$registry->addProvider($this->provider('direct'));

		$this->assertSame(['files', 'direct', 'first-app', 'second-app', 'leaf'], self::ids(registry: $registry));
	}//end testLoadersRunAfterTheBuiltinsInOrderAndBeforeTheLeaves()

	public function testABuiltinWinsADuplicateIdOverALoadedProvider(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[IntegrationRegistry] duplicate provider id "files" — keeping first registration'
		);
		$registry = new IntegrationRegistry($logger);
		$builtin  = $this->provider('files');
		$registry->setBuiltinLoader(
			static function () use ($registry, $builtin): void {
				$registry->addProvider($builtin);
			}
		);
		$registry->addProviderLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('files'));
			}
		);

		$this->assertSame(['files'], self::ids(registry: $registry));
		$this->assertSame($builtin, $registry->get('files'));
	}//end testABuiltinWinsADuplicateIdOverALoadedProvider()

	public function testALoaderInstalledAfterARunsAtOnce(): void {
		$registry = new IntegrationRegistry($this->createMock(LoggerInterface::class));
		$registry->addProvider($this->provider('direct'));
		$this->assertSame(['direct'], $registry->listIds());

		$runs = 0;
		$registry->addProviderLoader(
			function () use ($registry, &$runs): void {
				$runs++;
				$registry->addProvider($this->provider('late'));
			}
		);

		$this->assertSame(1, $runs);
		$this->assertSame(['direct', 'late'], $registry->listIds());
		$this->assertSame(1, $runs);
	}//end testALoaderInstalledAfterARunsAtOnce()

	public function testAThrowingLoaderIsLoggedAndTheOthersStillRun(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[IntegrationRegistry] provider loader failed: {message}',
			$this->callback(static fn (array $context): bool => $context['message'] === 'adapter broken')
		);
		$registry = new IntegrationRegistry($logger);
		$registry->addProviderLoader(
			static function (): void {
				throw new RuntimeException('adapter broken');
			}
		);
		$registry->addProviderLoader(
			function () use ($registry): void {
				$registry->addProvider($this->provider('s3'));
			}
		);

		$this->assertSame(['s3'], $registry->listIds());
	}//end testAThrowingLoaderIsLoggedAndTheOthersStillRun()

	public function testALoaderThatReadsTheRegistryDoesNotRunTwice(): void {
		$registry = new IntegrationRegistry($this->createMock(LoggerInterface::class));
		$runs = 0;
		$registry->addProviderLoader(
			function () use ($registry, &$runs): void {
				$runs++;
				$registry->listIds();
				$registry->addProvider($this->provider('s3'));
			}
		);

		$this->assertSame(['s3'], $registry->listIds());
		$this->assertSame(1, $runs);
	}//end testALoaderThatReadsTheRegistryDoesNotRunTwice()
}//end class
