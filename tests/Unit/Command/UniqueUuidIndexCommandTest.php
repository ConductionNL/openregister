<?php

/**
 * UniqueUuidIndexCommandTest: report duplicate uuids per object table and add the unique index where none exist.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Command\UniqueUuidIndexCommand;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\OpenRegister\Command\UniqueUuidIndexCommand::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableCommand::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableRun::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Repair\AddUniqueUuidIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class UniqueUuidIndexCommandTest extends TestCase {

	/**
	 * The table selection.
	 *
	 * @var MagicTableSelection&MockObject
	 */
	private MagicTableSelection&MockObject $selection;

	/**
	 * The index service.
	 *
	 * @var UniqueUuidIndex&MockObject
	 */
	private UniqueUuidIndex&MockObject $index;

	/**
	 * Three tables: one already unique, one with duplicates, one clean.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$register = new Register();
		$register->setSlug('zaken');
		$schema = new Schema();
		$schema->setSlug('zaak');

		$this->selection = $this->createMock(MagicTableSelection::class);
		$this->selection->method('registers')->willReturn([$register]);
		$this->selection->method('schemas')->willReturn([$schema]);
		$this->selection->method('tables')->willReturn(
			[
				new MagicTableTarget(register: $register, schema: $schema, tableName: 'oc_openregister_table_1_1'),
				new MagicTableTarget(register: $register, schema: $schema, tableName: 'oc_openregister_table_1_2'),
				new MagicTableTarget(register: $register, schema: $schema, tableName: 'oc_openregister_table_1_3'),
			]
		);

		$this->index = $this->createMock(UniqueUuidIndex::class);
		$this->index->method('isUnique')->willReturnCallback(static fn (string $tableName): bool => $tableName === 'oc_openregister_table_1_1');
		$this->index->method('duplicates')->willReturnCallback(
			static fn (string $tableName): array => match ($tableName) {
				'oc_openregister_table_1_2' => ['u-1' => 2, 'u-9' => 3],
				default => [],
			}
		);
	}//end setUp()

	/**
	 * Run the command.
	 *
	 * @param array<string, mixed> $options The command options.
	 *
	 * @return CommandTester
	 */
	private function runCommand(array $options=[]): CommandTester {
		$tester = new CommandTester(new UniqueUuidIndexCommand(selection: $this->selection, index: $this->index));
		$tester->execute($options);

		return $tester;
	}//end runCommand()

	/**
	 * The command is named and takes the selection options.
	 *
	 * @return void
	 */
	public function testDefinition(): void {
		$command = new UniqueUuidIndexCommand(selection: $this->selection, index: $this->index);

		$this->assertSame('openregister:unique-uuid-index', $command->getName());
		foreach (['dry-run', 'register', 'schema'] as $option) {
			$this->assertTrue($command->getDefinition()->hasOption($option), $option);
		}
	}//end testDefinition()

	/**
	 * A real run skips the unique table, reports the duplicates and adds the index to the clean table only.
	 *
	 * @return void
	 */
	public function testRunAddsTheIndexWhereThereAreNoDuplicates(): void {
		$this->index->expects($this->once())->method('add')->with('oc_openregister_table_1_3');

		$tester = $this->runCommand();
		$output = $tester->getDisplay();

		$this->assertSame(Command::SUCCESS, $tester->getStatusCode());
		$this->assertStringContainsString('Checking the unique uuid index of object tables', $output);
		$this->assertStringNotContainsString('(dry run)', $output);
		$this->assertStringNotContainsString('oc_openregister_table_1_1', $output);
		$this->assertStringContainsString(
			'zaken/zaak (oc_openregister_table_1_2): no unique uuid index added, resolve these duplicate uuids first: u-1 (2 rows), u-9 (3 rows)',
			$output
		);
		$this->assertStringContainsString('zaken/zaak (oc_openregister_table_1_3): added the unique uuid index', $output);
		$this->assertStringContainsString('Done. Tables=3 without the index=2 with duplicates=1 index added=1', $output);
	}//end testRunAddsTheIndexWhereThereAreNoDuplicates()

	/**
	 * A dry run reports what could be added and writes nothing.
	 *
	 * @return void
	 */
	public function testDryRunWritesNothing(): void {
		$this->index->expects($this->never())->method('add');

		$output = $this->runCommand(['--dry-run' => true])->getDisplay();

		$this->assertStringContainsString('Checking the unique uuid index of object tables (dry run)', $output);
		$this->assertStringContainsString('zaken/zaak (oc_openregister_table_1_3): no duplicates, the index can be added', $output);
		$this->assertStringContainsString('index added=0 (dry run, nothing written)', $output);
	}//end testDryRunWritesNothing()

	/**
	 * A selection that cannot be resolved fails with its message.
	 *
	 * @return void
	 */
	public function testUnresolvableSelectionFails(): void {
		$this->selection = $this->createMock(MagicTableSelection::class);
		$this->selection->method('registers')->willThrowException(new RuntimeException('Register "nope" not found'));
		$this->index->expects($this->never())->method('isUnique');

		$tester = $this->runCommand(['--register' => 'nope']);

		$this->assertSame(Command::FAILURE, $tester->getStatusCode());
		$this->assertStringContainsString('Register "nope" not found', $tester->getDisplay());
	}//end testUnresolvableSelectionFails()

	/**
	 * No registers or schemas leaves nothing to do.
	 *
	 * @return void
	 */
	public function testNothingSelectedDoesNothing(): void {
		$this->selection = $this->createMock(MagicTableSelection::class);
		$this->selection->method('registers')->willReturn([]);
		$this->selection->method('schemas')->willReturn([]);
		$this->index->expects($this->never())->method('isUnique');

		$tester = $this->runCommand();

		$this->assertSame(Command::SUCCESS, $tester->getStatusCode());
		$this->assertStringContainsString('nothing to do', $tester->getDisplay());
	}//end testNothingSelectedDoesNothing()
}//end class
