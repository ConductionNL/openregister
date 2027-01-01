<?php

/**
 * Direct tests for RbacSqlDialect::isMysql(): the provider is asked once and remembered; when it cannot be
 * asked the dialect assumes MySQL quoting and says so in the log.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RbacSqlDialect::class)]
final class RbacSqlDialectIsMysqlTest extends TestCase {

	/**
	 * A dialect over a connection reporting $provider; the container may be asked once only.
	 *
	 * @param string               $provider The database provider.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return RbacSqlDialect
	 */
	private function dialect(string $provider, ?LoggerInterface $logger=null): RbacSqlDialect {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn($provider);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(IDBConnection::class)->willReturn($db);

		return new RbacSqlDialect($container, ($logger ?? $this->createStub(LoggerInterface::class)));
	}

	/**
	 * MySQL is MySQL, asked once however often the question comes.
	 *
	 * @return void
	 */
	public function testMysqlIsRecognisedAndRemembered(): void {
		$dialect = $this->dialect(IDBConnection::PLATFORM_MYSQL);

		$this->assertTrue($dialect->isMysql());
		$this->assertTrue($dialect->isMysql());
	}

	/**
	 * Every other provider is not MySQL.
	 *
	 * @return void
	 */
	public function testOtherProvidersAreNotMysql(): void {
		$this->assertFalse($this->dialect(IDBConnection::PLATFORM_POSTGRES)->isMysql());
		$this->assertFalse($this->dialect(IDBConnection::PLATFORM_SQLITE)->isMysql());
		$this->assertFalse($this->dialect(IDBConnection::PLATFORM_ORACLE)->isMysql());
	}

	/**
	 * A provider that cannot be read means MySQL, with a warning, and is not asked again.
	 *
	 * @return void
	 */
	public function testAnUnreadableProviderMeansMysqlWithAWarning(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->willThrowException(new RuntimeException('no db'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicRbacHandler] Could not determine the database provider for quoting',
			$this->callback(static fn (array $context): bool => $context['exception'] === 'no db')
		);

		$dialect = new RbacSqlDialect($container, $logger);
		$this->assertTrue($dialect->isMysql());
		$this->assertTrue($dialect->isMysql());
	}
}//end class
