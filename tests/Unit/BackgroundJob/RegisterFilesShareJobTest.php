<?php

/**
 * Unit tests for RegisterFilesShareJob.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\RegisterFilesShareJob;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * The daily job re-checks only registers that ask for a share, and logs one that fails.
 */
#[CoversClass(\OCA\OpenRegister\BackgroundJob\RegisterFilesShareJob::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShare::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesSharePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShareRefusals::class)]
class RegisterFilesShareJobTest extends TestCase {

	/**
	 * A register with the given configuration and id.
	 *
	 * @param int                  $id            The id.
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Register
	 */
	private function register(int $id, array $configuration): Register {
		$register = new Register();
		$register->setId($id);
		$register->setConfiguration($configuration);
		return $register;
	}//end register()

	/**
	 * The job runs daily and is time-insensitive.
	 *
	 * @return void
	 */
	public function testTheJobRunsDailyAndTimeInsensitive(): void {
		$job = new RegisterFilesShareJob(
			time: $this->createMock(ITimeFactory::class),
			registers: $this->createMock(RegisterMapperInterface::class),
			share: $this->share(folders: $this->createMock(FolderManagementHandler::class)),
			logger: $this->createMock(LoggerInterface::class)
		);

		self::assertSame(86400, (new ReflectionProperty($job, 'interval'))->getValue($job));
		self::assertFalse($job->isTimeSensitive());
	}//end testTheJobRunsDailyAndTimeInsensitive()

	/**
	 * A real RegisterFilesShare over the given folder handler.
	 *
	 * @param FolderManagementHandler $folders The folder handler double.
	 *
	 * @return RegisterFilesShare
	 */
	private function share(FolderManagementHandler $folders): RegisterFilesShare {
		$manager = $this->createMock(IShareManager::class);
		$manager->method('getSharesBy')->willReturn([]);

		return new RegisterFilesShare(
			folders: $folders,
			refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
				schemas: $this->createMock(SchemaMapper::class),
				appConfig: $this->createMock(IAppConfig::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			shareManager: $manager,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end share()

	/**
	 * Registers without the setting are skipped; a failing reconcile is logged and the run goes on.
	 *
	 * @return void
	 */
	public function testSkipsRegistersWithoutTheSettingAndLogsAFailure(): void {
		$plain   = $this->register(id: 1, configuration: []);
		$failing = $this->register(id: 2, configuration: ['filesShare' => ['group' => 'team']]);
		$missing = $this->register(id: 3, configuration: ['filesShare' => ['group' => 'team']]);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('findAll')->with([], false)
			->willReturn([$plain, $failing, $missing]);

		$asked   = [];
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturnCallback(
			function (Register $register) use (&$asked) {
				$asked[] = $register->getId();
				if ($register->getId() === 2) {
					throw new RuntimeException('disk gone');
				}

				return null;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[RegisterFilesShareJob] reconcile failed',
			['register' => 2, 'error' => 'disk gone']
		);

		$job = new RegisterFilesShareJob(
			time: $this->createMock(ITimeFactory::class),
			registers: $registers,
			share: $this->share(folders: $folders),
			logger: $logger
		);
		(new ReflectionMethod($job, 'run'))->invoke($job, null);

		self::assertSame([2, 3], $asked);
	}//end testSkipsRegistersWithoutTheSettingAndLogsAFailure()
}//end class
