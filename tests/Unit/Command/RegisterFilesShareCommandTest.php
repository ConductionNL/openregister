<?php

/**
 * Unit tests for RegisterFilesShareCommand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\RegisterFilesShareCommand;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Switching a register's Files share on, off, or only re-checking it from the command line.
 */
#[CoversClass(\OCA\OpenRegister\Command\RegisterFilesShareCommand::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShare::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesSharePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShareRefusals::class)]
class RegisterFilesShareCommandTest extends TestCase {

	/**
	 * The register mapper double.
	 *
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface $registers;

	/**
	 * Whether the register has a folder.
	 *
	 * @var boolean
	 */
	private bool $hasFolder = true;

	/**
	 * Shares created through the share manager.
	 *
	 * @var list<IShare>
	 */
	private array $created = [];

	/**
	 * Set up the mapper double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
	}//end setUp()

	/**
	 * A command tester over a real RegisterFilesShare with doubles behind it.
	 *
	 * @return CommandTester
	 */
	private function tester(): CommandTester {
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturnCallback(
			fn (): ?Folder => $this->hasFolder === true ? $this->createMock(Folder::class) : null
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setAuthorization(['read' => ['team'], 'update' => ['team']]);
		$schemas->method('findMultiple')->willReturn([$schema]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$manager = $this->createMock(IShareManager::class);
		$manager->method('getSharesBy')->willReturn([]);
		$manager->method('newShare')->willReturnCallback(fn (): IShare => $this->createMock(IShare::class));
		$manager->method('createShare')->willReturnCallback(
			function (IShare $share): IShare {
				$this->created[] = $share;
				return $share;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(fn (string $gid): bool => $gid === 'team');

		$share = new RegisterFilesShare(
			folders: $folders,
			refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
				schemas: $schemas,
				appConfig: $appConfig,
				groupManager: $groups
			),
			shareManager: $manager,
			logger: $this->createMock(LoggerInterface::class)
		);

		return new CommandTester(new RegisterFilesShareCommand(registers: $this->registers, share: $share));
	}//end tester()

	/**
	 * A register with the given configuration, served by the mapper double.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Register
	 */
	private function register(array $configuration): Register {
		$register = new Register();
		$register->setSchemas([1]);
		$register->setConfiguration($configuration);
		$this->registers->method('find')->with('cases', false, false)->willReturn($register);
		return $register;
	}//end register()

	/**
	 * An unknown register fails with its message.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterFails(): void {
		$this->registers->method('find')->willThrowException(new RuntimeException('not found'));

		$tester = $this->tester();
		self::assertSame(Command::FAILURE, $tester->execute(['register' => 'nope']));
		self::assertStringContainsString('No such register: not found', $tester->getDisplay());
	}//end testAnUnknownRegisterFails()

	/**
	 * The command is named and takes the register argument.
	 *
	 * @return void
	 */
	public function testTheCommandIsConfigured(): void {
		$command = new RegisterFilesShareCommand(
			registers: $this->registers,
			share: new RegisterFilesShare(
				folders: $this->createMock(FolderManagementHandler::class),
				refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
					schemas: $this->createMock(SchemaMapper::class),
					appConfig: $this->createMock(IAppConfig::class),
					groupManager: $this->createMock(IGroupManager::class)
				),
				shareManager: $this->createMock(IShareManager::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		self::assertSame('openregister:register:files-share', $command->getName());
		self::assertTrue($command->getDefinition()->hasArgument('register'));
		foreach (['group', 'edit', 'off', 'check'] as $option) {
			self::assertTrue($command->getDefinition()->hasOption($option), $option);
		}
	}//end testTheCommandIsConfigured()

	/**
	 * --group with --edit stores an edit setting, saves the register and shares.
	 *
	 * @return void
	 */
	public function testGroupWithEditSwitchesTheShareOnForEditing(): void {
		$register = $this->register(configuration: []);
		$this->registers->expects($this->once())->method('update')->with(
			$this->callback(
				static fn (Register $saved): bool => $saved->getConfiguration()['filesShare'] === ['group' => 'team', 'permission' => 'edit']
			)
		)->willReturn($register);

		$tester = $this->tester();
		self::assertSame(Command::SUCCESS, $tester->execute(['register' => 'cases', '--group' => ' team ', '--edit' => true]));
		self::assertStringContainsString('Files share: shared', $tester->getDisplay());
		self::assertCount(1, $this->created);
	}//end testGroupWithEditSwitchesTheShareOnForEditing()

	/**
	 * --group without --edit stores a read setting.
	 *
	 * @return void
	 */
	public function testGroupWithoutEditSharesReadOnly(): void {
		$register = $this->register(configuration: []);
		$this->registers->expects($this->once())->method('update')->with(
			$this->callback(
				static fn (Register $saved): bool => $saved->getConfiguration()['filesShare'] === ['group' => 'team', 'permission' => 'read']
			)
		)->willReturn($register);

		self::assertSame(Command::SUCCESS, $this->tester()->execute(['register' => 'cases', '--group' => 'team']));
	}//end testGroupWithoutEditSharesReadOnly()

	/**
	 * --off removes the setting, saves and reports off.
	 *
	 * @return void
	 */
	public function testOffSwitchesTheShareOff(): void {
		$register = $this->register(configuration: ['filesShare' => ['group' => 'team'], 'other' => 1]);
		$this->registers->expects($this->once())->method('update')->with(
			$this->callback(static fn (Register $saved): bool => $saved->getConfiguration() === ['other' => 1])
		)->willReturn($register);

		$tester = $this->tester();
		self::assertSame(Command::SUCCESS, $tester->execute(['register' => 'cases', '--off' => true, '--group' => 'team']));
		self::assertStringContainsString('Files share: off', $tester->getDisplay());
		self::assertSame([], $this->created);
	}//end testOffSwitchesTheShareOff()

	/**
	 * --check alone does not save, and a refusal lists its reasons and fails.
	 *
	 * @return void
	 */
	public function testCheckOnlyReportsARefusalWithItsReasons(): void {
		$this->register(configuration: ['filesShare' => ['group' => 'ghosts']]);
		$this->registers->expects($this->never())->method('update');

		$tester = $this->tester();
		self::assertSame(Command::FAILURE, $tester->execute(['register' => 'cases', '--check' => true]));
		self::assertStringContainsString('Files share: refused', $tester->getDisplay());
		self::assertStringContainsString('  - group ghosts does not exist', $tester->getDisplay());
	}//end testCheckOnlyReportsARefusalWithItsReasons()

	/**
	 * A register without a folder is refused.
	 *
	 * @return void
	 */
	public function testARegisterWithoutAFolderIsRefused(): void {
		$this->register(configuration: []);
		$this->hasFolder = false;

		$tester = $this->tester();
		self::assertSame(Command::FAILURE, $tester->execute(['register' => 'cases']));
		self::assertStringContainsString('  - the register has no folder', $tester->getDisplay());
	}//end testARegisterWithoutAFolderIsRefused()
}//end class
