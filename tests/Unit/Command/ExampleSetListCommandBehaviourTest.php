<?php

/**
 * Tests for `occ openregister:example-set:list` against stubbed collaborators:
 * no sets, installed and not-installed sets, and the exact record lookups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetListCommand;
use OCA\OpenRegister\Command\ExampleSetListSources;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Drives the list command through CommandTester.
 */
class ExampleSetListCommandBehaviourTest extends TestCase {

	public function testNoSetsPrintsTheNoticeAndNeverReadsARecord(): void {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$catalogue->expects($this->once())->method('sets')->willReturn([]);
		$record = $this->createMock(ExampleSetRecordInterface::class);
		$record->expects($this->never())->method('read');
		$record->expects($this->never())->method('isInstalled');

		$tester = new CommandTester(new ExampleSetListCommand(sources: new ExampleSetListSources(catalogue: $catalogue, record: $record)));

		$this->assertSame(0, $tester->execute([]));
		$this->assertSame("No enabled app ships an example set.\n", $tester->getDisplay());
	}

	public function testEachSetIsListedWithItsStateAndApps(): void {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$catalogue->expects($this->once())->method('sets')->willReturn(
			[
				'demo'  => ['alpha', 'openregister'],
				'other' => ['beta'],
			]
		);

		$demoRecord  = ['users' => ['sanne' => 'created']];
		$otherRecord = ['users' => []];

		$record = $this->createMock(ExampleSetRecordInterface::class);
		$record->expects($this->exactly(2))->method('read')->willReturnCallback(
			static fn (string $set): array => ['demo' => $demoRecord, 'other' => $otherRecord][$set]
		);
		$record->expects($this->exactly(2))->method('isInstalled')->willReturnCallback(
			static fn (array $r): bool => $r !== $otherRecord
		);

		$tester = new CommandTester(new ExampleSetListCommand(sources: new ExampleSetListSources(catalogue: $catalogue, record: $record)));

		$this->assertSame(0, $tester->execute([]));
		$this->assertSame(
			"demo (installed): alpha, openregister\nother (not installed): beta\n",
			$tester->getDisplay()
		);
	}

	public function testARefusedInstallThatKeptItsPrerequisitesIsNotInstalled(): void {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$catalogue->method('sets')->willReturn(['kvk' => ['openregister', 'launchpad'], 'bare' => ['beta']]);

		// The refused kvk install imported two registers (one later removed again) and created one organisation.
		$kvkRecord = [
			'users'         => [],
			'registers'     => ['kvk' => [['appId' => 'openregister', 'jobId' => '7']], 'bag' => [['appId' => 'openregister', 'jobId' => '8']], 'brp' => []],
			'organisations' => ['0f6a3c1e-0000-4000-8000-000000000001'],
		];
		$record    = $this->createMock(ExampleSetRecordInterface::class);
		$record->method('read')->willReturnCallback(
			static fn (string $set): array => ['kvk' => $kvkRecord, 'bare' => []][$set]
		);
		$record->method('isInstalled')->willReturn(false);

		$tester = new CommandTester(new ExampleSetListCommand(sources: new ExampleSetListSources(catalogue: $catalogue, record: $record)));

		$this->assertSame(0, $tester->execute([]));
		$this->assertSame(
			"kvk (not installed, prerequisites kept: registers kvk, bag; organisations created: 1): openregister, launchpad\n"
			."bare (not installed): beta\n",
			$tester->getDisplay()
		);
	}

	public function testCommandIsRegisteredUnderItsName(): void {
		$command = new ExampleSetListCommand(
			sources: new ExampleSetListSources(
				catalogue: $this->createMock(ExampleSetCatalogueInterface::class),
				record: $this->createMock(ExampleSetRecordInterface::class)
			)
		);

		$this->assertSame('openregister:example-set:list', $command->getName());
		$this->assertSame(
			'List the example sets the enabled apps ship, and whether each is installed',
			$command->getDescription()
		);
	}
}//end class
