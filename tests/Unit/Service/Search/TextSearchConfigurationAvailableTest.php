<?php

/**
 * TextSearchConfiguration::available(): the configurations PostgreSQL offers, none when they cannot be listed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQL120Platform;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(TextSearchConfiguration::class)]
final class TextSearchConfigurationAvailableTest extends TestCase {

	public function testACatalogueThatCannotBeReadOffersNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQL120Platform::class));
		$db->expects($this->once())->method('executeQuery')->willThrowException(new RuntimeException('permission denied for pg_catalog'));

		$this->assertSame([], (new TextSearchConfiguration(db: $db, appConfig: $this->createMock(IAppConfig::class)))->available());
	}

	public function testAnotherDatabaseOffersNothingWithoutAsking(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$db->expects($this->never())->method('executeQuery');

		$this->assertSame([], (new TextSearchConfiguration(db: $db, appConfig: $this->createMock(IAppConfig::class)))->available());
	}
}
