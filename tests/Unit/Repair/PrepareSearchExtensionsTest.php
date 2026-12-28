<?php
/**
 * Unit tests for PrepareSearchExtensions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Migration\Version1Date20260901000000;
use OCA\OpenRegister\Migration\Version1Date20261113140300;
use OCA\OpenRegister\Repair\PrepareSearchExtensions;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The step runs the search extension bootstraps a schema-only install skips.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
 */
class PrepareSearchExtensionsTest extends TestCase {

	/**
	 * Statements the connection was asked to execute.
	 *
	 * @var list<string>
	 */
	private array $statements = [];

	/**
	 * On PostgreSQL both extensions and the fold wrapper are created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function testAFreshPostgresInstanceGetsTrigramsAndFolding(): void {
		$this->step(platform: $this->createMock(PostgreSQLPlatform::class))->run($this->createMock(IOutput::class));

		$this->assertSame(
			[
				'CREATE EXTENSION IF NOT EXISTS pg_trgm',
				'CREATE EXTENSION IF NOT EXISTS unaccent',
				Version1Date20261113140300::CREATE_FUNCTION,
			],
			$this->statements
		);
	}//end testAFreshPostgresInstanceGetsTrigramsAndFolding()

	/**
	 * On MariaDB nothing is created: folding comes from the collation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function testMariaDbNeedsNothing(): void {
		$this->step(platform: $this->createMock(MySQLPlatform::class))->run($this->createMock(IOutput::class));

		$this->assertSame([], $this->statements);
	}//end testMariaDbNeedsNothing()

	/**
	 * A failing step is reported and the other one still runs; the install goes on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function testAFailingStepIsReportedAndTheOtherStillRuns(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Could not prepare the trigram extension: no platform');

		$broken = $this->createMock(IDBConnection::class);
		$broken->method('getDatabasePlatform')->willThrowException(new RuntimeException('no platform'));

		$step = new PrepareSearchExtensions(
			trigrams: new Version1Date20260901000000($broken),
			folding: new Version1Date20261113140300($this->connection(platform: $this->createMock(PostgreSQLPlatform::class)))
		);
		$step->run($output);

		$this->assertSame(['CREATE EXTENSION IF NOT EXISTS unaccent', Version1Date20261113140300::CREATE_FUNCTION], $this->statements);
	}//end testAFailingStepIsReportedAndTheOtherStillRuns()

	/**
	 * The step on a connection for one database platform.
	 *
	 * @param object $platform The platform the connection reports.
	 *
	 * @return PrepareSearchExtensions
	 */
	private function step(object $platform): PrepareSearchExtensions {
		$connection = $this->connection(platform: $platform);

		return new PrepareSearchExtensions(
			trigrams: new Version1Date20260901000000($connection),
			folding: new Version1Date20261113140300($connection)
		);
	}//end step()

	/**
	 * A connection that records its statements and finds no extension installed.
	 *
	 * @param object $platform The platform the connection reports.
	 *
	 * @return IDBConnection
	 */
	private function connection(object $platform): IDBConnection {
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn(false);

		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn($platform);
		$connection->method('executeQuery')->willReturn($result);
		$connection->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				return 0;
			}
		);

		return $connection;
	}//end connection()
}//end class
