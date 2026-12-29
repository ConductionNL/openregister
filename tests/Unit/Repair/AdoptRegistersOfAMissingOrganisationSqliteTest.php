<?php

/**
 * Registers and schemas of a missing organisation get the default organisation (openregister#976).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AdoptRegistersOfAMissingOrganisation;
use OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only a row whose organisation names no organisation moves, and only to a default that exists.
 */
class AdoptRegistersOfAMissingOrganisationSqliteTest extends TestCase {
	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_organisations', 'openregister_registers', 'openregister_schemas']);
		$this->database->insert('openregister_organisations', ['id' => 1, 'uuid' => 'org-default', 'name' => 'Default']);
		$this->database->insert('openregister_organisations', ['id' => 2, 'uuid' => 'org-b', 'name' => 'B']);
		foreach (['registers' => 'openregister_registers', 'schemas' => 'openregister_schemas'] as $kind => $table) {
			foreach ([1 => 'org-b', 2 => 'org-gone', 3 => null, 4 => 'org-default'] as $id => $organisation) {
				$this->database->insert($table, ['id' => $id, 'uuid' => $kind . '-' . $id, 'title' => $kind . ' ' . $id, 'organisation' => $organisation]);
			}
		}
	}

	private function repair(string $default): AdoptRegistersOfAMissingOrganisation {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($default);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		return new AdoptRegistersOfAMissingOrganisation(new OrganisationAdoptionStore(db: $this->database->idbConnection(), config: $config), $logger);
	}

	/**
	 * @return array<int, string|null>
	 */
	private function organisations(string $table): array {
		$rows = $this->database->connection()->fetchAllAssociative('SELECT id, organisation FROM ' . $table . ' ORDER BY id');
		return array_column($rows, 'organisation', 'id');
	}

	public function testARowOfAMissingOrganisationGetsTheDefault(): void {
		$info = [];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$info): void {
			$info[] = $message;
		});

		$repair = $this->repair('org-default');
		$repair->run($output);
		$repair->run($output);

		$expected = [1 => 'org-b', 2 => 'org-default', 3 => null, 4 => 'org-default'];
		$this->assertSame($expected, $this->organisations('openregister_registers'));
		$this->assertSame($expected, $this->organisations('openregister_schemas'));
		$this->assertSame(
			[
				'Missing organisation: 1 registers and 1 schemas moved to the default organisation.',
				'Missing organisation: 0 registers and 0 schemas moved to the default organisation.',
			],
			$info
		);
	}

	public function testNothingMovesWithoutAnExistingDefault(): void {
		$this->repair('')->run($this->createMock(IOutput::class));
		$this->repair('org-also-gone')->run($this->createMock(IOutput::class));

		$this->assertSame('org-gone', $this->organisations('openregister_registers')[2]);
		$this->assertSame('org-gone', $this->organisations('openregister_schemas')[2]);
	}
}
