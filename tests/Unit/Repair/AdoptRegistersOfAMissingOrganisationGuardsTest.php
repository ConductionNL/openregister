<?php

/**
 * AdoptRegistersOfAMissingOrganisation: its name, an instance without the
 * organisations table, and a database that fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AdoptRegistersOfAMissingOrganisation;
use OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Repair\AdoptRegistersOfAMissingOrganisation::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore::class)]
class AdoptRegistersOfAMissingOrganisationGuardsTest extends TestCase {

	private IDBConnection&MockObject $db;

	private IAppConfig&MockObject $appConfig;

	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db        = $this->createMock(IDBConnection::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The step under test.
	 *
	 * @return AdoptRegistersOfAMissingOrganisation The step.
	 */
	private function step(): AdoptRegistersOfAMissingOrganisation {
		return new AdoptRegistersOfAMissingOrganisation(new OrganisationAdoptionStore(db: $this->db, config: $this->appConfig), $this->logger);
	}//end step()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testTheNameSaysWhatItDoes(): void {
		$this->assertSame('Give registers and schemas of a missing organisation the default organisation', $this->step()->getName());
	}//end testTheNameSaysWhatItDoes()

	/**
	 * Without an organisations table the step reads no configuration and reports nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheOrganisationsTableNothingRuns(): void {
		$this->db->expects($this->once())->method('tableExists')->with('openregister_organisations')->willReturn(false);
		$this->appConfig->expects($this->never())->method('getValueString');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step()->run($output);
	}//end testWithoutTheOrganisationsTableNothingRuns()

	/**
	 * A failing database is logged and the step is skipped, never thrown.
	 *
	 * @return void
	 */
	public function testAFailingDatabaseIsLoggedAndSkipped(): void {
		$failure = new RuntimeException('connection lost');
		$this->db->method('tableExists')->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')
			->with('[AdoptRegistersOfAMissingOrganisation] skipped: connection lost', ['exception' => $failure]);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->step()->run($output);
	}//end testAFailingDatabaseIsLoggedAndSkipped()
}//end class
