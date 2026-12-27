<?php

/**
 * Unit tests for ConnectorSourceLookup: loading an external provider's OpenConnector source.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Integration\ConnectorSourceLookup;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Integration\ConnectorSourceLookup
 */
final class ConnectorSourceLookupTest extends TestCase {

	/**
	 * A provider that declares a source.
	 *
	 * @param string|null $source The declared source uuid or slug.
	 *
	 * @return IntegrationProvider The provider.
	 */
	private function provider(?string $source): IntegrationProvider {
		$provider = $this->createMock(IntegrationProvider::class);
		$provider->method('getOpenConnectorSource')->willReturn($source);
		$provider->method('getId')->willReturn('wiki');

		return $provider;
	}

	/**
	 * A lookup whose container hands out the given object service.
	 *
	 * @param mixed $objects What the container returns for the object operations contract.
	 *
	 * @return ConnectorSourceLookup The lookup.
	 */
	private function lookup(mixed $objects): ConnectorSourceLookup {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return new ConnectorSourceLookup($container);
	}

	public function testBuildingTheLookupResolvesNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		new ConnectorSourceLookup($container);
	}

	public function testTheSourceIsReadFromTheNewestRegisterSlugWithoutRbacOrAudit(): void {
		$source  = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($source): ObjectEntity {
				$this->assertSame('wiki-source', $id);
				$this->assertSame('integriq', $options->register);
				$this->assertSame('source', $options->schema);
				$this->assertFalse($options->audit);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return $source;
			}
		);

		$this->assertSame($source, $this->lookup($objects)->load($this->provider('wiki-source')));
	}

	public function testAnOlderRegisterSlugIsTriedWhenTheNewestHoldsNone(): void {
		$source   = new ObjectEntity();
		$registers = [];
		$objects  = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (string $id, ObjectFindOptions $options) use ($source, &$registers): ObjectEntity {
				$registers[] = $options->register;
				if ($options->register === 'integriq') {
					throw new DoesNotExistException('no such register');
				}

				return $source;
			}
		);

		$this->assertSame($source, $this->lookup($objects)->load($this->provider('wiki-source')));
		$this->assertSame(['integriq', 'openconnector'], $registers);
	}

	public function testASourceNoRegisterHoldsIsMissing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('absent'));

		try {
			$this->lookup($objects)->load($this->provider('wiki-source'));
			$this->fail('A missing source must be refused.');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
			$this->assertSame('OpenConnector source "wiki-source" for integration "wiki" is missing or unreadable.', $e->getMessage());
			$this->assertNull($e->getPrevious());
		}
	}

	public function testAnUndeclaredSourceIsMissingWithoutAnyLookup(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->expectException(ProviderUnavailableException::class);
		(new ConnectorSourceLookup($container))->load($this->provider(null));
	}

	public function testAFailingLookupIsMissingWithTheFailureAsCause(): void {
		$failure = new RuntimeException('database down');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException($failure);

		try {
			$this->lookup($objects)->load($this->provider('wiki-source'));
			$this->fail('A failing lookup must be refused.');
		} catch (ProviderUnavailableException $e) {
			$this->assertSame(ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING, $e->getCause());
			$this->assertSame($failure, $e->getPrevious());
		}
	}

	public function testAContainerThatReturnsNoObjectServiceIsMissing(): void {
		try {
			$this->lookup(new \stdClass())->load($this->provider('wiki-source'));
			$this->fail('An unusable container must be refused.');
		} catch (ProviderUnavailableException $e) {
			$this->assertInstanceOf(RuntimeException::class, $e->getPrevious());
			$this->assertSame('The container did not return an ObjectService.', $e->getPrevious()->getMessage());
		}
	}
}//end class
