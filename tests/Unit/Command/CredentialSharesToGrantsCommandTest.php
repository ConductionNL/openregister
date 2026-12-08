<?php

/**
 * Unit tests for CredentialSharesToGrantsCommand.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\CredentialSharesToGrantsCommand;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Dry run by default, --apply writes, --rollback goes back, a failure fails the run.
 */
class CredentialSharesToGrantsCommandTest extends TestCase {
	/** @var CredentialShareGrantMigration&MockObject */
	private CredentialShareGrantMigration $migration;

	private CommandTester $tester;

	protected function setUp(): void {
		$this->migration = $this->createMock(CredentialShareGrantMigration::class);
		$this->migration->method('refusal')->willReturn('');
		$credential = new ObjectEntity();
		$credential->setUuid('cred-1');
		$this->migration->method('credentials')->willReturn([$credential]);
		$this->tester = new CommandTester(new CredentialSharesToGrantsCommand(migration: $this->migration, logger: $this->createMock(LoggerInterface::class)));
	}

	public function testDryRunByDefault(): void {
		$this->migration->expects($this->once())->method('migrate')->with($this->anything(), false)
			->willReturn([['principal' => 'user:alice', 'outcome' => 'would grant use']]);

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
		$display = $this->tester->getDisplay();
		$this->assertStringContainsString('cred-1 user:alice: would grant use', $display);
		$this->assertStringContainsString('DRY RUN: 1 credentials, 1 share entries, 0 failed.', $display);
	}

	public function testApplyWrites(): void {
		$this->migration->expects($this->once())->method('migrate')->with($this->anything(), true)
			->willReturn([['principal' => 'user:alice', 'outcome' => 'granted use']]);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--apply' => true]));
		$this->assertStringContainsString('1 credentials, 1 share entries, 0 failed.', $this->tester->getDisplay());
	}

	public function testRollbackGoesBack(): void {
		$this->migration->expects($this->never())->method('migrate');
		$this->migration->expects($this->once())->method('rollBack')->with($this->anything(), true)
			->willReturn([['principal' => 'user:alice', 'outcome' => 'revoked']]);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--apply' => true, '--rollback' => true]));
		$this->assertStringContainsString('1 migrated grants', $this->tester->getDisplay());
	}

	public function testAFailedEntryFailsTheRun(): void {
		$this->migration->method('migrate')->willReturn([['principal' => 'user:alice', 'outcome' => 'failed: nope']]);

		$this->assertSame(Command::FAILURE, $this->tester->execute(['--apply' => true]));
	}
}
