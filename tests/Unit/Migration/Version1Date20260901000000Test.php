<?php

/**
 * The pg_trgm re-run reports whether it installed the extension, found it, or could not create it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-searchable-property-index/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Exception;
use OCA\OpenRegister\Migration\Version1Date20260901000000;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

final class Version1Date20260901000000Test extends TestCase {
	/**
	 * Run the step on PostgreSQL with the given probe answers and CREATE outcome.
	 *
	 * @param list<mixed>    $probes  What each pg_extension probe returns; an Exception is thrown.
	 * @param Exception|null $refusal What CREATE EXTENSION throws, or null when it works.
	 *
	 * @return array{info: list<string>, warning: list<string>}
	 */
	private function runStep(array $probes, ?Exception $refusal): array {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$connection->method('executeQuery')->willReturnCallback(
			function () use (&$probes) {
				$answer = array_shift($probes);
				if ($answer instanceof Exception) {
					throw $answer;
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchOne')->willReturn($answer);
				return $result;
			}
		);
		$connection->expects($this->once())->method('executeStatement')
			->with('CREATE EXTENSION IF NOT EXISTS pg_trgm')
			->willReturnCallback(
				static function () use ($refusal): int {
					if ($refusal !== null) {
						throw $refusal;
					}

					return 0;
				}
			);

		return $this->collect($connection);
	}

	/**
	 * Run postSchemaChange on the connection and collect what it reported.
	 *
	 * @param IDBConnection $connection The connection double.
	 *
	 * @return array{info: list<string>, warning: list<string>}
	 */
	private function collect(IDBConnection $connection): array {
		$said   = ['info' => [], 'warning' => []];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message) use (&$said): void {
				$said['info'][] = $message;
			}
		);
		$output->method('warning')->willReturnCallback(
			function (string $message) use (&$said): void {
				$said['warning'][] = $message;
			}
		);

		(new Version1Date20260901000000($connection))->postSchemaChange($output, static fn () => null, []);

		return $said;
	}

	public function testANonPostgresDatabaseIsSkipped(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$connection->expects($this->never())->method('executeStatement');

		$said = $this->collect($connection);

		$this->assertCount(1, $said['info']);
		$this->assertStringContainsString('PostgreSQL only', $said['info'][0]);
	}

	public function testAnInstalledExtensionIsANoOpReRun(): void {
		$said = $this->runStep(probes: [1], refusal: null);

		$this->assertSame(['pg_trgm extension already installed (no-op re-run)'], $said['info']);
		$this->assertSame([], $said['warning']);
	}

	public function testAMissingExtensionIsInstalled(): void {
		$said = $this->runStep(probes: [false], refusal: null);

		$this->assertStringContainsString('installed by re-run', $said['info'][0]);
		$this->assertSame([], $said['warning']);
	}

	public function testAFailedProbeStillTriesTheInstall(): void {
		$said = $this->runStep(probes: [new Exception('permission denied for pg_extension')], refusal: null);

		$this->assertStringContainsString('installed by re-run', $said['info'][0]);
	}

	public function testARefusedCreateIsFineWhenTheExtensionTurnsOutToExist(): void {
		$said = $this->runStep(probes: [new Exception('no probe'), 1], refusal: new Exception('must be superuser'));

		$this->assertSame(['pg_trgm extension already installed'], $said['info']);
		$this->assertSame([], $said['warning']);
	}

	public function testARefusedCreateWithoutTheExtensionWarnsWithTheReason(): void {
		$said = $this->runStep(probes: [false, false], refusal: new Exception('must be superuser'));

		$this->assertSame([], $said['info']);
		$this->assertCount(1, $said['warning']);
		$this->assertStringContainsString('could not be created (must be superuser)', $said['warning'][0]);
	}

	public function testARefusedCreateWhoseReProbeFailsWarns(): void {
		$said = $this->runStep(probes: [false, new Exception('gone')], refusal: new Exception('must be superuser'));

		$this->assertCount(1, $said['warning']);
	}
}//end class
