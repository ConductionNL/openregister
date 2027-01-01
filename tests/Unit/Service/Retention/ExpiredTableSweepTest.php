<?php

/**
 * Tests for ExpiredTableSweep: one opted-in table of the expired-object sweep.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Retention\ExpiredTableSweep;
use OCA\OpenRegister\Service\Retention\ExpiryDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Retention\ExpiredTableSweep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ExpiredTableSweepTest extends TestCase {

	/**
	 * A sweep carries its table and expiry, and changes data unless it is a dry run.
	 *
	 * @return void
	 */
	public function testItCarriesTheTableAndTheMode(): void {
		$register = new Register();
		$schema   = new Schema();
		$schema->setConfiguration(['x-openregister' => ['expiry' => ['action' => 'delete']]]);
		$declaration = ExpiryDeclaration::of(schema: $schema);
		$this->assertNotNull($declaration);

		$sweep = new ExpiredTableSweep(register: $register, schema: $schema, declaration: $declaration);
		$this->assertSame([$register, $schema, $declaration, false], [$sweep->register, $sweep->schema, $sweep->declaration, $sweep->dryRun]);
		$this->assertTrue((new ExpiredTableSweep(register: $register, schema: $schema, declaration: $declaration, dryRun: true))->dryRun);
	}//end testItCarriesTheTableAndTheMode()
}//end class
