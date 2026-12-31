<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Service\Hardening\FloorBreach;
use OCA\OpenRegister\Service\Hardening\HardeningFloorException;
use OCA\OpenRegister\Service\IdentifierSchemeMigrationRunningException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Two exceptions whose bodies no test reached: the identifier-scheme migration refusal
 * naming the running run, and the hardening floor refusal as the API returns it.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\IdentifierSchemeMigrationRunningException::class)]
#[CoversClass(\OCA\OpenRegister\Service\Hardening\HardeningFloorException::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierSchemeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\FloorBreach::class)]
class ExceptionBodiesDirectTest extends TestCase {

	public function testARunningMigrationIsNamedInTheMessage(): void {
		$run = new IdentifierSchemeRun();
		$run->setId(7);
		$run->setSchemaId(12);
		$run->setProperty('zaaknummer');
		$run->setStartedBy('beheerder');
		$previous = new RuntimeException('lock');

		$e = new IdentifierSchemeMigrationRunningException('zaak-2026', $run, $previous);

		$this->assertSame(
			'Sequence "zaak-2026" is already being migrated (run 7 on schema 12, property "zaaknummer", started by beheerder); wait until that migration has finished.',
			$e->getMessage()
		);
		$this->assertSame($run, $e->getRunning());
		$this->assertSame($previous, $e->getPrevious());
	}//end testARunningMigrationIsNamedInTheMessage()

	public function testARunWithoutStarterWasStartedByTheSystem(): void {
		$run = new IdentifierSchemeRun();
		$run->setId(1);
		$run->setSchemaId(2);
		$run->setProperty('nummer');

		$this->assertStringContainsString('started by the system)', (new IdentifierSchemeMigrationRunningException('s', $run))->getMessage());
	}//end testARunWithoutStarterWasStartedByTheSystem()

	public function testWithoutARunTheMessageNamesOnlyTheSequence(): void {
		$e = new IdentifierSchemeMigrationRunningException('zaak-2026');

		$this->assertSame('Sequence "zaak-2026" is already being migrated; wait until that migration has finished.', $e->getMessage());
		$this->assertNull($e->getRunning());
	}//end testWithoutARunTheMessageNamesOnlyTheSequence()

	public function testTheFloorRefusalCarriesTheBreach(): void {
		$e = new HardeningFloorException(new FloorBreach('sessionLifetime', 3600, 86400, '<='), 'Above the floor');

		$this->assertSame(
			['error' => 'Above the floor', 'control' => 'sessionLifetime', 'floor' => 3600, 'proposed' => 86400, 'comparator' => '<='],
			$e->toArray()
		);
	}//end testTheFloorRefusalCarriesTheBreach()
}//end class
