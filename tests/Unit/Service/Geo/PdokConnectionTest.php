<?php

/**
 * Tests for PdokConnection: it keeps the app manager and the container it was
 * given, carries no transport until one is set, and withTransport() returns a
 * copy that routes the geocoder's requests through the given transport while
 * leaving the original untouched.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Geo;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Geo\PdokConnection;
use OCA\OpenRegister\Service\Geo\PdokGeocoder;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Geo\PdokConnection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Geo\PdokGeocoder::class)]
final class PdokConnectionTest extends TestCase {

	/**
	 * A fresh connection keeps its services and has no transport.
	 *
	 * @return void
	 */
	public function testAFreshConnectionKeepsItsServicesAndHasNoTransport(): void {
		$appManager = $this->createStub(IAppManager::class);
		$container  = $this->createStub(ContainerInterface::class);

		$connection = new PdokConnection(appManager: $appManager, container: $container);

		$this->assertSame($appManager, $connection->appManager);
		$this->assertSame($container, $connection->container);
		$this->assertNull($connection->transport());
	}//end testAFreshConnectionKeepsItsServicesAndHasNoTransport()

	/**
	 * withTransport() returns a copy with the transport; the original keeps none,
	 * and withTransport(null) clears it again.
	 *
	 * @return void
	 */
	public function testWithTransportReturnsACopy(): void {
		$connection = new PdokConnection(appManager: $this->createStub(IAppManager::class), container: $this->createStub(ContainerInterface::class));

		$wired = $connection->withTransport(static fn (string $url, array $params): array => ['url' => $url]);

		$this->assertNotSame($connection, $wired);
		$this->assertNull($connection->transport());
		$this->assertSame(['url' => 'u'], ($wired->transport())('u', []));
		$this->assertSame($connection->appManager, $wired->appManager);
		$this->assertNull($wired->withTransport(null)->transport());
	}//end testWithTransportReturnsACopy()

	/**
	 * A geocoder built on a connection with a transport is available and sends
	 * its free search through that transport.
	 *
	 * @return void
	 */
	public function testTheGeocoderUsesTheConnectionsTransport(): void {
		$calls = [];
		$connection = (new PdokConnection(appManager: $this->createStub(IAppManager::class), container: $this->createStub(ContainerInterface::class)))
			->withTransport(
				static function (string $url, array $params) use (&$calls): array {
					$calls[] = [$url, $params['q'] ?? null];
					return ['response' => ['docs' => []]];
				}
			);

		$geocoder = new PdokGeocoder(connection: $connection, logger: new NullLogger());

		$this->assertTrue($geocoder->isAvailable());
		$this->assertSame([], $geocoder->geocodeFree('Markt 1'));
		$this->assertCount(1, $calls);
		$this->assertSame('Markt 1', $calls[0][1]);
	}//end testTheGeocoderUsesTheConnectionsTransport()
}//end class
