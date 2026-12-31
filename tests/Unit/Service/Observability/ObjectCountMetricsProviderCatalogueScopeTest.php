<?php

/**
 * ObjectCountMetricsProvider limits information_schema reads to this database, per platform.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Observability\ObjectCountMetricsProvider::class)]
final class ObjectCountMetricsProviderCatalogueScopeTest extends TestCase {

	/**
	 * The scope condition for a connection.
	 *
	 * @param IDBConnection $db The connection
	 *
	 * @return string
	 */
	private function scope(IDBConnection $db): string {
		$provider = new ObjectCountMetricsProvider($db, $this->createMock(IConfig::class), $this->createMock(LoggerInterface::class));
		return (new \ReflectionMethod(ObjectCountMetricsProvider::class, 'catalogueScope'))->invoke($provider);
	}//end scope()

	/**
	 * PostgreSQL scopes to the current schema.
	 *
	 * @return void
	 */
	public function testPostgresScopesToTheCurrentSchema(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));

		$this->assertSame('table_schema = current_schema()', $this->scope($db));
	}//end testPostgresScopesToTheCurrentSchema()

	/**
	 * A connection that cannot name its platform falls back to the MySQL form.
	 *
	 * @return void
	 */
	public function testAnUnnameablePlatformFallsBackToDatabase(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willThrowException(new RuntimeException('not connected'));

		$this->assertSame('table_schema = DATABASE()', $this->scope($db));
	}//end testAnUnnameablePlatformFallsBackToDatabase()
}//end class
