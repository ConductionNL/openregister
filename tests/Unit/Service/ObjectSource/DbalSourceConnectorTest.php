<?php

/**
 * DbalSourceConnector opens source connections through the breaker, counts outcomes and fails closed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Service\Dbal\DbalConnectionException;
use OCA\OpenRegister\Service\Dbal\DbalConnectionFactory;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\DbalSourceConnector::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dbal\DbalConnectionException::class)]
final class DbalSourceConnectorTest extends TestCase {

	/**
	 * A source with id 42 and the given driver.
	 *
	 * @param string $driver The configured driver.
	 *
	 * @return Source
	 */
	private function source(string $driver = 'pdo_pgsql'): Source {
		$source = new Source();
		$source->setId(42);
		$source->setAuthConfig(['driver' => $driver]);
		return $source;
	}//end source()

	/**
	 * A real in-memory connection, usable as a WeakMap key.
	 *
	 * @return Connection
	 */
	private function connection(): Connection {
		return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
	}//end connection()

	/**
	 * A connection that cannot be made is recorded as a failure on the breaker and rethrown.
	 *
	 * @return void
	 */
	public function testAFailedConnectionIsRecordedAndRethrown(): void {
		$source = $this->source();

		$failure = new DbalConnectionException('host unreachable');
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->expects($this->once())->method('getConnection')->with($source)->willThrowException($failure);

		$breakers = $this->createMock(DependencyBreakerInterface::class);
		$breakers->method('sourceKey')->with('42')->willReturn('source:42');
		$breakers->expects($this->once())->method('allow')->with('source:42');
		$breakers->expects($this->once())->method('recordFailure')->with('source:42');

		$connector = new DbalSourceConnector(connectionFactory: $factory, breakers: $breakers);

		try {
			$connector->connect(source: $source);
			$this->fail('The connection failure was swallowed.');
		} catch (DbalConnectionException $e) {
			$this->assertSame($failure, $e);
		}
	}//end testAFailedConnectionIsRecordedAndRethrown()

	/**
	 * Without breakers the factory's connection is answered as is.
	 *
	 * @return void
	 */
	public function testUnguardedConnectGoesStraightToTheFactory(): void {
		$connection = $this->connection();
		$factory    = $this->createMock(DbalConnectionFactory::class);
		$factory->expects($this->once())->method('getConnection')->willReturn($connection);

		$connector = new DbalSourceConnector(connectionFactory: $factory);

		$this->assertSame($connection, $connector->connect(source: $this->source()));
		$connector->countOutcome(connection: $connection, failed: true);
	}//end testUnguardedConnectGoesStraightToTheFactory()

	/**
	 * A query outcome counts on the breaker key of the connection it ran on.
	 *
	 * @return void
	 */
	public function testOutcomesCountOnTheConnectionsKey(): void {
		$connection = $this->connection();
		$factory    = $this->createMock(DbalConnectionFactory::class);
		$factory->method('getConnection')->willReturn($connection);

		$breakers = $this->createMock(DependencyBreakerInterface::class);
		$breakers->method('sourceKey')->willReturn('source:42');
		$breakers->expects($this->once())->method('recordSuccess')->with('source:42');
		$breakers->expects($this->once())->method('recordFailure')->with('source:42');

		$connector = new DbalSourceConnector(connectionFactory: $factory, breakers: $breakers);
		$connector->connect(source: $this->source());

		$connector->countOutcome(connection: $connection, failed: false);
		$connector->countOutcome(connection: $connection, failed: true);

		// A connection this connector never opened counts nowhere.
		$connector->countOutcome(connection: $this->connection(), failed: true);
	}//end testOutcomesCountOnTheConnectionsKey()

	/**
	 * A missing driver answers null; an unreachable database with its driver present fails closed (503).
	 *
	 * @return void
	 */
	public function testConnectUnlessDriverMissing(): void {
		$factory = $this->createMock(DbalConnectionFactory::class);
		$factory->method('getConnection')->willThrowException(new DbalConnectionException('down'));
		$factory->method('isDriverAvailable')->willReturnCallback(fn (string $driver): bool => $driver === 'pdo_pgsql');

		$connector = new DbalSourceConnector(connectionFactory: $factory);

		$this->assertTrue($connector->driverMissing(source: $this->source(driver: 'oci8')));
		$this->assertFalse($connector->driverMissing(source: $this->source()));
		$this->assertNull($connector->connectUnlessDriverMissing(source: $this->source(driver: 'oci8')));

		try {
			$connector->connectUnlessDriverMissing(source: $this->source());
			$this->fail('An unreachable database was not refused.');
		} catch (DbalObjectSourceException $e) {
			$this->assertSame(503, $e->getStatusCode());
		}
	}//end testConnectUnlessDriverMissing()
}//end class
