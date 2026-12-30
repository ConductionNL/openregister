<?php

/**
 * DatabaseServerProfile::describe per database platform.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Exception;
use OCA\OpenRegister\Controller\Support\DatabaseServerProfile;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * MySQL is told apart from MariaDB, PostgreSQL reports its version and whether pgvector is installed, SQLite and others are named.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\DatabaseServerProfile::class)]
class DatabaseServerProfileDirectTest extends TestCase {
	private function platform(?string $name): object {
		if ($name === null) {
			return new \stdClass();
		}
		return new class($name) {
			public function __construct(private readonly string $name) {
			}

			public function getName(): string {
				return $this->name;
			}
		};
	}

	private function dbResult(mixed $one, array $rows = []): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($one);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		return $result;
	}

	private function connection(?string $platform, array $results = [], ?Exception $failure = null): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->platform($platform));
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($results, $failure): IPreparedStatement {
				if ($failure !== null) {
					throw $failure;
				}
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturn($results[$sql]);
				return $statement;
			}
		);
		return $db;
	}

	public function testMariaDbIsToldApartAndItsVersionShortened(): void {
		$db      = $this->connection('mysql', ['SELECT VERSION()' => $this->dbResult('10.11.6-MariaDB-0+deb12u1')]);
		$profile = (new DatabaseServerProfile($db, $this->createMock(LoggerInterface::class)))->describe();

		$this->assertSame('MariaDB', $profile['type']);
		$this->assertSame('10.11.6', $profile['version']);
		$this->assertSame('mysql', $profile['platform']);
		$this->assertFalse($profile['vectorSupport']);
		$this->assertSame('pgvector for PostgreSQL', $profile['recommendedPlugin']);
		$this->assertSame([], $profile['extensions']);
	}

	public function testMySqlKeepsAVersionWithoutThreeParts(): void {
		$db      = $this->connection('mysql', ['SELECT VERSION()' => $this->dbResult('8.0')]);
		$profile = (new DatabaseServerProfile($db, $this->createMock(LoggerInterface::class)))->describe();
		$this->assertSame('MySQL', $profile['type']);
		$this->assertSame('8.0', $profile['version']);
	}

	public function testAnUnreadableMySqlVersionIsLoggedAndUnknown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');
		$profile = (new DatabaseServerProfile($this->connection('mariadb', [], new Exception('denied')), $logger))->describe();
		$this->assertSame('MySQL/MariaDB', $profile['type']);
		$this->assertSame('Unknown', $profile['version']);
	}

	public function testPostgresWithPgvectorSupportsVectors(): void {
		$db = $this->connection(
			'postgresql',
			[
				'SELECT VERSION()' => $this->dbResult('PostgreSQL 16.4 on x86_64-pc-linux-gnu'),
				'SELECT extname, extversion FROM pg_extension ORDER BY extname' => $this->dbResult(
					null,
					[['extname' => 'plpgsql', 'extversion' => '1.0'], ['extname' => 'vector', 'extversion' => '0.7.0']]
				),
			]
		);
		$profile = (new DatabaseServerProfile($db, $this->createMock(LoggerInterface::class)))->describe();

		$this->assertSame('PostgreSQL', $profile['type']);
		$this->assertSame('16.4', $profile['version']);
		$this->assertTrue($profile['vectorSupport']);
		$this->assertSame('pgvector (installed)', $profile['recommendedPlugin']);
		$this->assertSame(
			[['name' => 'plpgsql', 'version' => '1.0'], ['name' => 'vector', 'version' => '0.7.0']],
			$profile['extensions']
		);
	}

	public function testPostgresWithoutPgvectorRecommendsIt(): void {
		$db = $this->connection(
			'postgresql',
			[
				'SELECT VERSION()' => $this->dbResult('PostgreSQL 15.2'),
				'SELECT extname, extversion FROM pg_extension ORDER BY extname' => $this->dbResult(null, [['extname' => 'plpgsql', 'extversion' => '1.0']]),
			]
		);
		$profile = (new DatabaseServerProfile($db, $this->createMock(LoggerInterface::class)))->describe();
		$this->assertFalse($profile['vectorSupport']);
		$this->assertSame('pgvector (not installed)', $profile['recommendedPlugin']);
		$this->assertSame('15.2', $profile['version']);
	}

	public function testPostgresThatCannotBeAskedIsUnknownAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$profile = (new DatabaseServerProfile($this->connection('postgresql', [], new Exception('denied')), $logger))->describe();
		$this->assertSame('PostgreSQL', $profile['type']);
		$this->assertSame('Unknown', $profile['version']);
		$this->assertSame([], $profile['extensions']);
	}

	public function testSqliteAndUnknownPlatformsAreNamed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$sqlite = (new DatabaseServerProfile($this->connection('sqlite'), $logger))->describe();
		$this->assertSame('SQLite', $sqlite['type']);
		$this->assertSame('Unknown', $sqlite['version']);
		$this->assertSame('sqlite-vss or migrate to PostgreSQL', $sqlite['recommendedPlugin']);

		$other = (new DatabaseServerProfile($this->connection('oracle'), $logger))->describe();
		$this->assertSame('Unknown', $other['type']);
		$this->assertNull($other['recommendedPlugin']);

		$nameless = (new DatabaseServerProfile($this->connection(null), $logger))->describe();
		$this->assertSame('unknown', $nameless['platform']);
	}
}
