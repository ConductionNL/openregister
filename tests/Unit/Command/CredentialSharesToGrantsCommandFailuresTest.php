<?php

/**
 * CredentialSharesToGrantsCommand: a refused migration, unreadable credentials
 * and a migration that throws for one credential.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Command
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\CredentialSharesToGrantsCommand;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(\OCA\OpenRegister\Command\CredentialSharesToGrantsCommand::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Command\CredentialSharesRun::class)]
class CredentialSharesToGrantsCommandFailuresTest extends TestCase {

	/**
	 * A refusal stops the run before any credential is read.
	 *
	 * @return void
	 */
	public function testARefusalStopsTheRun(): void {
		$migration = $this->createMock(CredentialShareGrantMigration::class);
		$migration->method('refusal')->willReturn('The grants table is missing.');
		$migration->expects($this->never())->method('credentials');

		$tester = new CommandTester(new CredentialSharesToGrantsCommand(migration: $migration, logger: $this->createMock(LoggerInterface::class)));

		$this->assertSame(Command::FAILURE, $tester->execute(['--apply' => true]));
		$this->assertStringContainsString('The grants table is missing.', $tester->getDisplay());
	}//end testARefusalStopsTheRun()

	/**
	 * Credentials that cannot be read fail the run and say why.
	 *
	 * @return void
	 */
	public function testUnreadableCredentialsFailTheRun(): void {
		$migration = $this->createMock(CredentialShareGrantMigration::class);
		$migration->method('refusal')->willReturn('');
		$migration->method('credentials')->willThrowException(new RuntimeException('table locked'));
		$migration->expects($this->never())->method('migrate');

		$tester = new CommandTester(new CredentialSharesToGrantsCommand(migration: $migration, logger: $this->createMock(LoggerInterface::class)));

		$this->assertSame(Command::FAILURE, $tester->execute([]));
		$this->assertStringContainsString('Could not read the credentials: table locked', $tester->getDisplay());
	}//end testUnreadableCredentialsFailTheRun()

	/**
	 * A migration that throws for a credential is one failed line, and the run fails.
	 *
	 * @return void
	 */
	public function testAThrowingMigrationIsAFailedLine(): void {
		$credential = new ObjectEntity();
		$credential->setUuid('cred-9');
		$migration = $this->createMock(CredentialShareGrantMigration::class);
		$migration->method('refusal')->willReturn('');
		$migration->method('credentials')->willReturn([$credential]);
		$migration->method('migrate')->willThrowException(new RuntimeException('grant store down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'OpenRegister: credential shares to grants',
			['credentials' => 1, 'lines' => 1, 'failed' => 1, 'apply' => true, 'rollback' => false]
		);

		$tester = new CommandTester(new CredentialSharesToGrantsCommand(migration: $migration, logger: $logger));

		$this->assertSame(Command::FAILURE, $tester->execute(['--apply' => true]));
		$this->assertStringContainsString('cred-9 *: failed: grant store down', $tester->getDisplay());
	}//end testAThrowingMigrationIsAFailedLine()
}//end class
