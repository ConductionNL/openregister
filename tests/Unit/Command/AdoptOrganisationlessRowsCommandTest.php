<?php

/**
 * openregister:adopt-organisationless-rows: stored objects without an
 * organisation get the organisation of their register, schema or instance.
 * A dry run unless --apply is given.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\AdoptOrganisationlessRowsCommand;
use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Organisation\OrganisationlessRowAdoption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The command over three tables: one with nothing to adopt, one with an organisation to give, one without.
 */
#[CoversClass(\OCA\OpenRegister\Command\AdoptOrganisationlessRowsCommand::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableCommand::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableRun::class)]
#[UsesClass(\OCA\OpenRegister\Command\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class AdoptOrganisationlessRowsCommandTest extends TestCase {

	/**
	 * The table selection.
	 *
	 * @var MagicTableSelection&MockObject
	 */
	private MagicTableSelection&MockObject $selection;

	/**
	 * The adoption service.
	 *
	 * @var OrganisationlessRowAdoption&MockObject
	 */
	private OrganisationlessRowAdoption&MockObject $adoption;

	/**
	 * Three tables and what the adoption service says of each.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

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

		$this->adoption = $this->createMock(OrganisationlessRowAdoption::class);
		$this->adoption->method('count')->willReturnCallback(
			static fn (string $tableName): int => match ($tableName) {
				'oc_openregister_table_1_2' => 5,
				'oc_openregister_table_1_3' => 2,
				default => 0,
			}
		);
		$this->adoption->method('organisationFor')->willReturnCallback(
			static fn (MagicTableTarget $target): ?string => ($target->tableName === 'oc_openregister_table_1_2' ? 'org-gemeente' : null)
		);
	}//end setUp()

	/**
	 * Run the command with these options.
	 *
	 * @param array<string, mixed> $options The options.
	 *
	 * @return CommandTester The tester after the run.
	 */
	private function runCommand(array $options=[]): CommandTester {
		$tester = new CommandTester(new AdoptOrganisationlessRowsCommand(selection: $this->selection, adoption: $this->adoption));
		$tester->execute($options);

		return $tester;
	}//end runCommand()

	/**
	 * The command's name and options.
	 *
	 * @return void
	 */
	public function testDefinition(): void {
		$command = new AdoptOrganisationlessRowsCommand(selection: $this->selection, adoption: $this->adoption);

		$this->assertSame('openregister:adopt-organisationless-rows', $command->getName());
		foreach (['apply', 'dry-run', 'register', 'schema'] as $option) {
			$this->assertTrue($command->getDefinition()->hasOption($option), $option);
		}
	}//end testDefinition()

	/**
	 * Without --apply nothing is written; the report says what would be and that it was a dry run.
	 *
	 * @return void
	 */
	public function testWithoutApplyItIsADryRun(): void {
		$this->adoption->expects($this->never())->method('adopt');

		$tester = $this->runCommand();
		$output = $tester->getDisplay();

		$this->assertSame(Command::SUCCESS, $tester->getStatusCode());
		$this->assertStringContainsString('Giving stored objects without an organisation one (dry run)', $output);
		$this->assertStringNotContainsString('oc_openregister_table_1_1', $output);
		$this->assertStringContainsString('(oc_openregister_table_1_2): without organisation=5 organisation=org-gemeente updated=0', $output);
		$this->assertStringContainsString('(oc_openregister_table_1_3): without organisation=2 organisation=none updated=0', $output);
		$this->assertStringContainsString(
			'Done. Tables=3 without organisation=7 updated=0 tables without any organisation to give=1 (dry run, nothing written; add --apply to write)',
			$output
		);
	}//end testWithoutApplyItIsADryRun()

	/**
	 * With --apply the organisation is written where there is one to give, and only there.
	 *
	 * @return void
	 */
	public function testApplyWritesWhereThereIsAnOrganisationToGive(): void {
		$this->adoption->expects($this->once())->method('adopt')
			->with('oc_openregister_table_1_2', 'org-gemeente')
			->willReturn(5);

		$tester = $this->runCommand(['--apply' => true]);
		$output = $tester->getDisplay();

		$this->assertSame(Command::SUCCESS, $tester->getStatusCode());
		$this->assertStringNotContainsString('dry run', $output);
		$this->assertStringContainsString('(oc_openregister_table_1_2): without organisation=5 organisation=org-gemeente updated=5', $output);
		$this->assertStringContainsString('Done. Tables=3 without organisation=7 updated=5 tables without any organisation to give=1', $output);
	}//end testApplyWritesWhereThereIsAnOrganisationToGive()
}//end class
