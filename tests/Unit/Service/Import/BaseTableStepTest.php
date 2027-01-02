<?php

/**
 * Tests for BaseTableStep and BaseStagedImport: the value objects BaseImportRun passes between its steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\BaseTableStep;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseTableStep::class)]
#[CoversClass(\OCA\OpenRegister\Service\Import\BaseStagedImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPass::class)]
#[UsesClass(BaseImportTarget::class)]
#[UsesClass(BaseImportWriteMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
final class BaseTableStepTest extends TestCase {

	/**
	 * A step defaults to the rows pass without an export path, and finds its source table in the pass.
	 *
	 * @return void
	 */
	public function testAStepFindsItsSourceTable(): void {
		$klanten = new BaseTable(name: 'klanten', columns: [], rows: []);
		$pass    = new BaseImportPass(
			set: new BaseSet(name: 'crm', source: 'airtable', tables: [$klanten]),
			proposal: [],
			target: new BaseImportTarget(registerId: 1, schemaIds: ['klanten' => 2]),
			mode: new BaseImportWriteMode(policy: 'upsert', user: null)
		);

		$step = new BaseTableStep(pass: $pass, table: 'klanten', withDeferred: false);
		$this->assertFalse($step->withDeferred);
		$this->assertSame('', $step->path);
		$this->assertSame($klanten, $step->source());
		$this->assertNull((new BaseTableStep(pass: $pass, table: 'orders', withDeferred: true, path: '/tmp/x'))->source());
	}//end testAStepFindsItsSourceTable()

	/**
	 * A staged import reads its id and parameters from the job, and its owner from the actor, else the starter.
	 *
	 * @return void
	 */
	public function testAStagedImportReadsItsJob(): void {
		$job    = ['id' => '7', 'parameters' => ['format' => 'airtable'], 'startedBy' => 'starter'];
		$staged = new BaseStagedImport(job: $job, path: '/tmp/base', user: null);
		$this->assertSame(7, $staged->jobId());
		$this->assertSame(['format' => 'airtable'], $staged->parameters());
		$this->assertSame('starter', $staged->owner());

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$this->assertSame('admin', (new BaseStagedImport(job: $job, path: '/tmp/base', user: $user))->owner());
		$this->assertSame([], (new BaseStagedImport(job: ['id' => 1], path: '', user: null))->parameters());
		$this->assertSame('', (new BaseStagedImport(job: ['id' => 1], path: '', user: null))->owner());
	}//end testAStagedImportReadsItsJob()
}//end class
