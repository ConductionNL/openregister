<?php

/**
 * Characterisation tests pinning the exact output of the document-store:move command.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\DocumentStoreMoveCommand;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentStoreMove;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Pins the options, the move report and the purge report of the command.
 */
class DocumentStoreMoveCommandOutputTest extends TestCase {

	/** @var DocumentStoreMove&MockObject */
	private DocumentStoreMove $move;

	private CommandTester $tester;

	protected function setUp(): void {
		parent::setUp();
		$this->move = $this->createMock(DocumentStoreMove::class);
		$this->tester = new CommandTester(new DocumentStoreMoveCommand(move: $this->move));
	}

	public function testDeclaresNameAndOptions(): void {
		$command = new DocumentStoreMoveCommand(move: $this->move);
		$this->assertSame('openregister:document-store:move', $command->getName());
		$definition = $command->getDefinition();
		foreach (['to', 'register', 'dry-run', 'without-earlier-versions', 'purge-source'] as $name) {
			$this->assertTrue($definition->hasOption($name), $name);
		}

		$this->assertTrue($definition->getOption('to')->isValueRequired());
		$this->assertTrue($definition->getOption('register')->isValueRequired());
		$this->assertFalse($definition->getOption('dry-run')->acceptValue());
		$this->assertFalse($definition->getOption('without-earlier-versions')->acceptValue());
		$this->assertFalse($definition->getOption('purge-source')->acceptValue());
		$this->assertStringContainsString('Move OpenRegister', $command->getDescription());
	}

	public function testMissingTargetIsRefused(): void {
		$this->move->expects($this->never())->method('move');
		$this->assertSame(Command::FAILURE, $this->tester->execute([]));
		$this->assertStringContainsString('Pass --to with the target folder', $this->tester->getDisplay());
	}

	public function testNonNumericRegisterIsRefused(): void {
		$this->move->expects($this->never())->method('move');
		$this->assertSame(Command::FAILURE, $this->tester->execute(['--to' => 'new', '--register' => 'abc']));
		$this->assertStringContainsString('--register takes a register id.', $this->tester->getDisplay());
	}

	public function testOptionsArePassedAndOutcomesPrinted(): void {
		$outcome = new DocumentMoveOutcome(registerId: 7, name: 'Docs', state: DocumentMoveOutcome::SWITCHED);
		$outcome->folders = 2;
		$outcome->files = 3;
		$outcome->versions = 4;
		$outcome->shares = 5;
		$outcome->objects = 6;
		$outcome->notes = ['kept'];

		$this->move->expects($this->once())->method('move')
			->with($this->callback(static function (DocumentStoreMoveOptions $options): bool {
				return $options->target === '/new/' && $options->registerId === 7
					&& $options->dryRun === true && $options->withoutVersions === true;
			}))
			->willReturn(['outcomes' => [$outcome], 'rootSwitched' => true]);

		$code = $this->tester->execute([
			'--to' => '/new/',
			'--register' => '7',
			'--dry-run' => true,
			'--without-earlier-versions' => true,
		]);

		$this->assertSame(Command::SUCCESS, $code);
		$this->assertSame(
			"Register 7 (Docs): switched; 2 folders, 3 files, 4 earlier versions, 5 shares, 6 objects.\n"
			."  note: kept\n"
			."Every register is switched: the document store root is now \"new\".\n",
			$this->tester->getDisplay()
		);
	}

	public function testRefusedOutcomeFails(): void {
		$outcome = new DocumentMoveOutcome(registerId: 1, name: 'A');
		$outcome->refuse(reason: 'no space');
		$this->move->method('move')->willReturn(['outcomes' => [$outcome], 'rootSwitched' => false]);

		$this->assertSame(Command::FAILURE, $this->tester->execute(['--to' => 'x']));
		$display = $this->tester->getDisplay();
		$this->assertStringContainsString('Register 1 (A): refused;', $display);
		$this->assertStringContainsString('  refused: no space', $display);
		$this->assertStringNotContainsString('Every register is switched', $display);
	}

	public function testMoveExceptionIsPrinted(): void {
		$this->move->method('move')->willThrowException(new \RuntimeException('boom'));
		$this->assertSame(Command::FAILURE, $this->tester->execute(['--to' => 'x']));
		$this->assertStringContainsString('boom', $this->tester->getDisplay());
	}

	public function testPurgeWithoutOldTree(): void {
		$this->move->expects($this->never())->method('move');
		$this->move->method('purge')->willReturn(['deleted' => false, 'path' => null, 'unmapped' => []]);
		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--purge-source' => true]));
		$this->assertSame("There is no old document tree to purge.\n", $this->tester->getDisplay());
	}

	public function testPurgeDeletes(): void {
		$this->move->method('purge')->willReturn(['deleted' => true, 'path' => 'old', 'unmapped' => []]);
		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--purge-source' => true]));
		$this->assertSame("Deleted the old document tree \"old\".\n", $this->tester->getDisplay());
	}

	public function testPurgeRefusedListsUnmapped(): void {
		$this->move->method('purge')->willReturn(['deleted' => false, 'path' => 'old', 'unmapped' => ['a.txt', 'b.txt']]);
		$this->assertSame(Command::FAILURE, $this->tester->execute(['--purge-source' => true]));
		$this->assertSame(
			"Nothing deleted: 2 items in \"old\" have no verified copy:\n  a.txt\n  b.txt\n",
			$this->tester->getDisplay()
		);
	}
}
