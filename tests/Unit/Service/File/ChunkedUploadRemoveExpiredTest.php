<?php

/**
 * ChunkedUploadRemoveExpiredTest
 *
 * ChunkedUploadService::removeExpired called directly: the cleanup job's
 * test mocks the service, so no test ran the sweep itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec exclude Unit test of expired chunked-upload cleanup; no capability spec of its own.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\UploadSession;
use OCA\OpenRegister\Db\UploadSessionMapper;
use OCA\OpenRegister\Kernel\Contracts\UploadSettingsReaderInterface;
use OCA\OpenRegister\Service\File\ChunkedUploadService;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * The expired-session sweep: parts folder and row removed, failures logged and not counted.
 */
class ChunkedUploadRemoveExpiredTest extends TestCase {

	/**
	 * Folders deleted, by path.
	 *
	 * @var array<int, string>
	 */
	private array $deletedFolders = [];

	/**
	 * Sessions deleted, by upload id.
	 *
	 * @var array<int, string>
	 */
	private array $deletedSessions = [];

	/**
	 * Warnings logged, with their context.
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $warnings = [];

	/**
	 * The moment findExpired was asked about.
	 *
	 * @var DateTime|null
	 */
	private ?DateTime $askedAt = null;

	/**
	 * A session with an upload id.
	 *
	 * @param string $uploadId The upload id.
	 *
	 * @return UploadSession
	 */
	private function session(string $uploadId): UploadSession {
		$session = new UploadSession();
		$session->setUploadId($uploadId);
		return $session;
	}//end session()

	/**
	 * The service over the given expired sessions, existing folders and failing deletes.
	 *
	 * @param array<int, UploadSession> $expired       What findExpired answers.
	 * @param array<int, string>        $folders       Upload ids that have a parts folder.
	 * @param array<int, string>        $failingDelete Upload ids whose row delete throws.
	 * @param array<int, string>        $failingFolder Upload ids whose parts folder delete throws.
	 *
	 * @return ChunkedUploadService
	 */
	private function service(array $expired, array $folders, array $failingDelete = [], array $failingFolder = []): ChunkedUploadService {
		$sessions = $this->createMock(UploadSessionMapper::class);
		$sessions->method('findExpired')->willReturnCallback(
			function (DateTime $now) use ($expired): array {
				$this->askedAt = $now;
				return $expired;
			}
		);
		$sessions->method('delete')->willReturnCallback(
			function (UploadSession $session) use ($failingDelete): UploadSession {
				if (in_array($session->getUploadId(), $failingDelete, true) === true) {
					throw new RuntimeException('row locked');
				}

				$this->deletedSessions[] = $session->getUploadId();
				return $session;
			}
		);

		$appData = $this->createMock(IAppData::class);
		$appData->method('getFolder')->willReturnCallback(
			function (string $path) use ($folders, $failingFolder): ISimpleFolder {
				if (in_array(substr($path, strlen('uploads/')), $folders, true) === false) {
					throw new NotFoundException($path);
				}

				$folder = $this->createMock(ISimpleFolder::class);
				$folder->method('delete')->willReturnCallback(
					function () use ($path, $failingFolder): void {
						if (in_array(substr($path, strlen('uploads/')), $failingFolder, true) === true) {
							throw new RuntimeException('folder busy');
						}

						$this->deletedFolders[] = $path;
					}
				);
				return $folder;
			}
		);
		$appData->expects($this->never())->method('newFolder');
		$factory = $this->createMock(IAppDataFactory::class);
		$factory->method('get')->with('openregister')->willReturn($appData);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-11-14 12:00:00'));

		$logger = new class($this->warnings) extends AbstractLogger {
			/**
			 * Collects warnings.
			 *
			 * @param array $warnings The shared list.
			 */
			public function __construct(private array &$warnings) {
			}//end __construct()

			/**
			 * Record one line.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->warnings[] = [(string) $level . ' ' . (string) $message, $context];
			}//end log()
		};

		return new ChunkedUploadService(
			new \OCA\OpenRegister\Service\File\ChunkedUploadStorage(sessions: $sessions, appDataFactory: $factory, settings: $this->createMock(UploadSettingsReaderInterface::class), clock: $clock),
			new \OCA\OpenRegister\Service\File\ChunkedUploadOutput(files: $this->createMock(FileWriterInterface::class)),
			$logger
		);
	}//end service()

	/**
	 * Every expired session loses its parts folder and its row; the count is what was removed.
	 *
	 * @return void
	 */
	public function testExpiredSessionsAreRemovedWithTheirParts(): void {
		$service = $this->service([$this->session('a'), $this->session('b')], ['a', 'b']);

		$this->assertSame(2, $service->removeExpired());
		$this->assertSame(['uploads/a', 'uploads/b'], $this->deletedFolders);
		$this->assertSame(['a', 'b'], $this->deletedSessions);
		$this->assertSame('2026-11-14 12:00:00', $this->askedAt?->format('Y-m-d H:i:s'));
		$this->assertSame([], $this->warnings);
	}//end testExpiredSessionsAreRemovedWithTheirParts()

	/**
	 * A session whose parts folder is already gone still has its row removed, and no folder is made for it.
	 *
	 * @return void
	 */
	public function testASessionWithoutPartsIsStillRemoved(): void {
		$service = $this->service([$this->session('gone')], []);

		$this->assertSame(1, $service->removeExpired());
		$this->assertSame([], $this->deletedFolders);
		$this->assertSame(['gone'], $this->deletedSessions);
	}//end testASessionWithoutPartsIsStillRemoved()

	/**
	 * A session that cannot be removed is logged with its upload id, not counted, and does not stop the sweep.
	 *
	 * @return void
	 */
	public function testAFailedRemovalIsLoggedAndTheSweepGoesOn(): void {
		$service = $this->service([$this->session('a'), $this->session('stuck'), $this->session('c')], ['a', 'stuck', 'c'], ['stuck']);

		$this->assertSame(2, $service->removeExpired());
		$this->assertSame(['a', 'c'], $this->deletedSessions);
		$this->assertCount(1, $this->warnings);
		$this->assertSame('warning [ChunkedUploadService] Could not remove an expired upload session', $this->warnings[0][0]);
		$this->assertSame('stuck', $this->warnings[0][1]['uploadId']);
		$this->assertSame('row locked', $this->warnings[0][1]['error']);
	}//end testAFailedRemovalIsLoggedAndTheSweepGoesOn()

	/**
	 * Parts go before the row: when the parts cannot be removed the row stays, so the next sweep retries them.
	 *
	 * @return void
	 */
	public function testPartsThatCannotBeRemovedKeepTheRowForTheNextSweep(): void {
		$service = $this->service([$this->session('busy')], ['busy'], [], ['busy']);

		$this->assertSame(0, $service->removeExpired());
		$this->assertSame([], $this->deletedSessions);
		$this->assertSame('folder busy', $this->warnings[0][1]['error']);
	}//end testPartsThatCannotBeRemovedKeepTheRowForTheNextSweep()

	/**
	 * Nothing expired removes nothing.
	 *
	 * @return void
	 */
	public function testNothingExpiredRemovesNothing(): void {
		$service = $this->service([], []);

		$this->assertSame(0, $service->removeExpired());
		$this->assertSame([], $this->deletedSessions);
	}//end testNothingExpiredRemovesNothing()
}//end class
