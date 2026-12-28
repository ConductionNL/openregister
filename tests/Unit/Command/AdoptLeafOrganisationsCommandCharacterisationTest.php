<?php

/**
 * Characterisation tests for AdoptLeafOrganisationsCommand: its option definition and rollback path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\AdoptLeafOrganisationsCommand;
use OCA\OpenRegister\Command\LeafOrganisationStores;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Pins the command's name, options and rollback output.
 */
final class AdoptLeafOrganisationsCommandCharacterisationTest extends TestCase {

	/**
	 * Build the command over mocked collaborators.
	 *
	 * @param array<int, array<string, mixed>> $rows   The leaf rows the reader returns.
	 * @param OrganisationMapper&MockObject    $mapper The organisation mapper.
	 *
	 * @return AdoptLeafOrganisationsCommand The command.
	 */
	private function command(array $rows, OrganisationMapper $mapper): AdoptLeafOrganisationsCommand {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsBySlug')->willReturn($rows);

		return new AdoptLeafOrganisationsCommand(stores: new LeafOrganisationStores(organisationMapper: $mapper, objectService: $objectService), logger: $this->createMock(LoggerInterface::class)
		);

	}//end command()

	/**
	 * An organisation the adoption created.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return Organisation The organisation.
	 */
	private function adopted(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setSlug('adopted-'.$uuid);

		return $organisation;

	}//end adopted()

	/**
	 * The name, description and every option keep their mode, help text and default.
	 *
	 * @return void
	 */
	public function testDefinitionIsUnchanged(): void {
		$command    = $this->command(rows: [], mapper: $this->createMock(OrganisationMapper::class));
		$definition = $command->getDefinition();

		self::assertSame('openregister:organisations:adopt', $command->getName());
		self::assertSame(
			'Adopt a leaf app\'s own organisation objects into OpenRegister\'s Organisation, '
			.'preserving each uuid and recording a merge where the same legal entity already exists.',
			$command->getDescription()
		);

		$options = [];
		foreach ($definition->getOptions() as $option) {
			$options[$option->getName()] = [
				$option->getShortcut(),
				$option->isValueRequired(),
				$option->acceptValue(),
				$option->getDescription(),
				$option->getDefault(),
			];
		}

		self::assertSame(
			[
				'register' => [null, true, true, 'The register slug holding the leaf organisation objects (for example `publication`).', null],
				'schema'   => [null, true, true, 'The leaf schema slug to adopt from. Defaults to `organization`.', 'organization'],
				'apply'    => [null, false, false, 'Actually write. Without this flag the command reports what it WOULD do.', false],
				'rollback' => [
					null,
					false,
					false,
					'Undo an earlier adoption of this register and schema: remove the Organisations it created that nobody joined or merged into since.',
					false,
				],
			],
			$options
		);

	}//end testDefinitionIsUnchanged()

	/**
	 * A rollback over no rows reports zero and succeeds, in dry-run mode by default.
	 *
	 * @return void
	 */
	public function testRollbackOverNoRows(): void {
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->expects($this->never())->method('findMultipleByUuid');
		$tester = new CommandTester($this->command(rows: [['name' => 'No uuid']], mapper: $mapper));

		self::assertSame(Command::SUCCESS, $tester->execute(['--register' => 'pub', '--rollback' => true]));
		self::assertSame(
			"Running in DRY-RUN mode — nothing will be written. Re-run with --apply to adopt.\n"
			."Rollback done. Removed=0, kept=0, failed=0 (dry run — nothing written)\n",
			$tester->getDisplay()
		);

	}//end testRollbackOverNoRows()

	/**
	 * An applied rollback removes what it can, and one failed removal fails the command.
	 *
	 * @return void
	 */
	public function testAppliedRollbackWithAFailure(): void {
		$mapper = $this->createMock(OrganisationMapper::class);
		$mapper->expects($this->once())->method('findMultipleByUuid')->with(['a-1', 'b-2'])
			->willReturn([$this->adopted(uuid: 'a-1'), $this->adopted(uuid: 'b-2')]);
		$mapper->method('findAll')->willReturn([]);
		$mapper->method('delete')->willReturnCallback(
			static function (Organisation $organisation): Organisation {
				if ($organisation->getUuid() === 'b-2') {
					throw new RuntimeException('locked');
				}

				return $organisation;
			}
		);

		$rows   = [['@self' => ['uuid' => 'a-1']], ['uuid' => 'b-2'], ['name' => 'No uuid']];
		$tester = new CommandTester($this->command(rows: $rows, mapper: $mapper));

		self::assertSame(Command::FAILURE, $tester->execute(['--register' => 'pub', '--rollback' => true, '--apply' => true]));
		self::assertSame(
			"  REMOVED a-1\n  FAILED b-2: locked\nRollback done. Removed=1, kept=0, failed=1\n",
			$tester->getDisplay()
		);

	}//end testAppliedRollbackWithAFailure()

}//end class
