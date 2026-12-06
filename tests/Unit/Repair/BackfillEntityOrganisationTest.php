<?php

/**
 * BackfillEntityOrganisation: an upgrade never fails over it.
 *
 * The stamping itself is proven against PostgreSQL in the PR (a live run on a
 * sandbox Nextcloud); these cover the two guards.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\BackfillEntityOrganisation;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class BackfillEntityOrganisationTest extends TestCase {

	public function testWithoutTheEntityTablesItDoesNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(false);
		$db->expects($this->never())->method('getQueryBuilder');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		(new BackfillEntityOrganisation($db, $this->createMock(LoggerInterface::class)))->run($output);
	}

	public function testADatabaseErrorIsLoggedAndTheUpgradeGoesOn(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('tableExists')->willReturn(true);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('gone'));

		(new BackfillEntityOrganisation($db, $logger))->run($this->createMock(IOutput::class));
	}
}
