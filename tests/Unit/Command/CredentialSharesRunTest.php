<?php

/**
 * Unit tests for CredentialSharesRun, the counts of one shares-to-grants run.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Command\CredentialSharesRun;
use OCA\OpenRegister\Command\CredentialSharesToGrantsCommand;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @covers \OCA\OpenRegister\Command\CredentialSharesRun
 * @uses   \OCA\OpenRegister\Command\CredentialSharesToGrantsCommand
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 */
class CredentialSharesRunTest extends TestCase {

	/**
	 * A fresh run counts nothing, is a dry run of share entries and succeeds.
	 *
	 * @return void
	 */
	public function testAFreshRunIsAnEmptyDryRun(): void {
		$run = new CredentialSharesRun(apply: false, rollback: false);

		$this->assertSame('DRY RUN: 0 credentials, 0 share entries, 0 failed.', $run->summaryLine());
		$this->assertSame(Command::SUCCESS, $run->exitCode());
		$this->assertSame(
			['credentials' => 0, 'lines' => 0, 'failed' => 0, 'apply' => false, 'rollback' => false],
			$run->logContext()
		);
	}//end testAFreshRunIsAnEmptyDryRun()

	/**
	 * Recording counts the credential and each line, formats the lines and fails on a failed one.
	 *
	 * @return void
	 */
	public function testRecordCountsAndFormatsTheLines(): void {
		$run = new CredentialSharesRun(apply: true, rollback: true);

		$printed = $run->record(
			uuid: 'cred-1',
			outcomes: [['principal' => 'user:alice', 'outcome' => 'revoked'], ['principal' => 'group:b', 'outcome' => 'failed: gone']]
		);
		$this->assertSame([], $run->record(uuid: 'cred-2', outcomes: []));

		$this->assertSame(['cred-1 user:alice: revoked', 'cred-1 group:b: failed: gone'], $printed);
		$this->assertSame('2 credentials, 2 migrated grants, 1 failed.', $run->summaryLine());
		$this->assertSame(Command::FAILURE, $run->exitCode());
		$this->assertSame(
			['credentials' => 2, 'lines' => 2, 'failed' => 1, 'apply' => true, 'rollback' => true],
			$run->logContext()
		);
	}//end testRecordCountsAndFormatsTheLines()

	/**
	 * The options come from the console input.
	 *
	 * @return void
	 */
	public function testFromInputReadsTheOptions(): void {
		$command = new CredentialSharesToGrantsCommand(
			migration: $this->createMock(CredentialShareGrantMigration::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$input = new ArrayInput(['--rollback' => true], $command->getDefinition());

		$run = CredentialSharesRun::fromInput(input: $input);

		$this->assertFalse($run->apply);
		$this->assertTrue($run->rollback);
	}//end testFromInputReadsTheOptions()

	/**
	 * A credential without share entries still counts as read.
	 *
	 * @return void
	 */
	public function testACredentialWithoutEntriesIsCounted(): void {
		$first = new ObjectEntity();
		$first->setUuid('cred-1');
		$second = new ObjectEntity();
		$second->setUuid('cred-2');
		$migration = $this->createMock(CredentialShareGrantMigration::class);
		$migration->method('refusal')->willReturn('');
		$migration->method('credentials')->willReturn([$first, $second]);
		$migration->method('migrate')->willReturnOnConsecutiveCalls([['principal' => 'user:alice', 'outcome' => 'would grant use']], []);

		$tester = new CommandTester(new CredentialSharesToGrantsCommand(migration: $migration, logger: $this->createMock(LoggerInterface::class)));

		$this->assertSame(Command::SUCCESS, $tester->execute([]));
		$this->assertStringContainsString('DRY RUN: 2 credentials, 1 share entries, 0 failed.', $tester->getDisplay());
	}//end testACredentialWithoutEntriesIsCounted()
}//end class
