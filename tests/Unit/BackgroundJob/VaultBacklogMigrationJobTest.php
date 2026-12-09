<?php

/**
 * VaultBacklogMigrationJobTest: the job runs the sweep and logs only when something moved (#4010).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\VaultBacklogMigrationJob;
use OCA\OpenRegister\Service\Credential\VaultBacklogMigrator;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class VaultBacklogMigrationJobTest extends TestCase {

	public function testASweepThatMovedSecretsLogsTheCounts(): void {
		$tally    = ['migrated' => 2, 'cleared' => 1, 'kept' => 3];
		$migrator = $this->createMock(VaultBacklogMigrator::class);
		$migrator->expects($this->once())->method('migrate')->willReturn($tally);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('[VaultBacklogMigrationJob] vault credential sweep', $tally);

		$job = new VaultBacklogMigrationJob($this->createMock(ITimeFactory::class), $migrator, $logger);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}

	public function testASweepThatOnlyKeptRowsLogsNothing(): void {
		$migrator = $this->createMock(VaultBacklogMigrator::class);
		$migrator->method('migrate')->willReturn(['migrated' => 0, 'cleared' => 0, 'kept' => 4]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$job = new VaultBacklogMigrationJob($this->createMock(ITimeFactory::class), $migrator, $logger);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}
}
