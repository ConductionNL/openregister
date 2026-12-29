<?php

/**
 * Existing object files move into the openregister account, keeping their ids.
 *
 * The file tree is an in-memory tree of paths and ids. A move rewrites the
 * paths under the moved node and keeps every id, which is what a rename on
 * local storage does.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-existing-files-move-into-openregisters-own-account-req-ofoa-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\FileOwnershipHandler;
use OCA\OpenRegister\Files\Service\File\ObjectFileMigration;
use OCA\OpenRegister\Files\Service\File\ObjectFileMigrationFiles;
use OCA\OpenRegister\Files\Service\File\ObjectFileMigrationSettings;
use OCA\OpenRegister\Files\Service\File\ObjectFileMoveAccountPreparer;
use OCA\OpenRegister\Files\Service\File\ObjectFileMovePlanner;
use OCA\OpenRegister\Files\Service\File\ObjectFileNameClash;
use OCA\OpenRegister\Files\Service\File\ObjectFileShareReowner;
use OCA\OpenRegister\Service\File\DocumentStore;
use OCP\Encryption\IManager as IEncryptionManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\Storage\IStorage;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Merge, suffix, keep ids on every storage, refuse only a storage that cannot be read.
 */
class ObjectFileMigrationTest extends TestCase {

	/**
	 * The tree: path => ['dir' => bool, 'id' => int].
	 *
	 * @var array<string, array{dir: bool, id: int}>
	 */
	private array $tree = [];

	private int $nextId = 1000;

	private bool $local = true;

	private bool $encrypted = false;

	private bool $objectStore = false;

	private bool $unreadable = false;

	private bool $newIdsOnMove = false;

	private bool $listingFails = false;

	private string $quota = 'default';

	/**
	 * File ids that have shares of their own.
	 *
	 * @var array<int, int>
	 */
	private array $sharedIds = [];

	/**
	 * @var array<string, string>
	 */
	private array $appConfigValues = [];

	protected function setUp(): void {
		parent::setUp();
		$this->tree = [];
		foreach (['openregister', 'alice', 'bob', 'carol'] as $uid) {
			$this->tree['/' . $uid . '/files'] = ['dir' => true, 'id' => $this->nextId++];
		}
	}//end setUp()

	private function add(string $path, bool $dir, ?int $id = null, ?string $content = null): int {
		$id = ($id ?? $this->nextId++);
		$this->tree[$path] = ['dir' => $dir, 'id' => $id];
		if ($content !== null) {
			$this->tree[$path]['content'] = $content;
		}

		return $id;
	}//end add()

	private function node(string $path): Node {
		$entry = $this->tree[$path];
		$mock = $this->createMock($entry['dir'] === true ? Folder::class : File::class);
		$mock->method('getPath')->willReturn($path);
		$mock->method('getName')->willReturn(basename($path));
		$mock->method('getId')->willReturn($entry['id']);

		$storage = $this->createMock(IStorage::class);
		$storage->method('isLocal')->willReturnCallback(fn (): bool => $this->local);
		$storage->method('instanceOfStorage')->willReturnCallback(
			fn (string $class): bool => $this->objectStore === true && $class === 'OC\\Files\\ObjectStore\\ObjectStoreStorage'
		);
		$mock->method('getStorage')->willReturnCallback(
			function () use ($storage): IStorage {
				if ($this->unreadable === true) {
					throw new \RuntimeException('storage gone');
				}

				return $storage;
			}
		);

		$mock->method('move')->willReturnCallback(
			function (string $target) use ($path): Node {
				if (isset($this->tree[$target]) === true) {
					throw new \RuntimeException('target exists: ' . $target);
				}

				foreach (array_keys($this->tree) as $p) {
					if ($p === $path || str_starts_with($p, $path . '/') === true) {
						$entry = $this->tree[$p];
						if ($this->newIdsOnMove === true && $entry['dir'] === false) {
							$entry['id'] = $this->nextId++;
						}

						$this->tree[$target . substr($p, strlen($path))] = $entry;
						unset($this->tree[$p]);
					}
				}

				return $this->node($target);
			}
		);
		if ($entry['dir'] === false) {
			$content = ($entry['content'] ?? 'content of file ' . $entry['id']);
			$mock->method('getSize')->willReturn(strlen($content));
			$mock->method('hash')->willReturnCallback(
				function (string $type) use ($entry, $content): string {
					if (($entry['unreadable'] ?? false) === true) {
						throw new \RuntimeException('cannot read the content');
					}

					return hash($type, $content);
				}
			);
		}

		$mock->method('delete')->willReturnCallback(
			function () use ($path): void {
				unset($this->tree[$path]);
			}
		);

		if ($entry['dir'] === true) {
			$mock->method('getDirectoryListing')->willReturnCallback(
				function () use ($path): array {
					if ($this->listingFails === true) {
						throw new \RuntimeException('listing failed');
					}

					$children = [];
					foreach (array_keys($this->tree) as $p) {
						if (dirname($p) === $path) {
							$children[] = $this->node($p);
						}
					}

					return $children;
				}
			);
			$mock->method('nodeExists')->willReturnCallback(fn (string $name): bool => isset($this->tree[$path . '/' . $name]));
			$mock->method('get')->willReturnCallback(
				function (string $name) use ($path): Node {
					if (isset($this->tree[$path . '/' . $name]) === false) {
						throw new NotFoundException($name);
					}

					return $this->node($path . '/' . $name);
				}
			);
			$mock->method('newFolder')->willReturnCallback(
				function (string $name) use ($path): Node {
					$this->add($path . '/' . $name, true);
					return $this->node($path . '/' . $name);
				}
			);
		}//end if

		return $mock;
	}//end node()

	private function migration(): ObjectFileMigration {
		$users = [];
		foreach (['openregister', 'alice', 'bob', 'carol'] as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('setQuota')->willReturnCallback(function (string $quota): void {
				$this->quota = $quota;
			});
			$users[$uid] = $user;
		}

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnCallback(fn (string $uid): Node => $this->node('/' . $uid . '/files'));

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('callForSeenUsers')->willReturnCallback(
			function (\Closure $callback) use ($users): void {
				foreach ($users as $user) {
					$callback($user);
				}
			}
		);

		$ownership = $this->createMock(FileOwnershipHandler::class);
		$ownership->method('getUser')->willReturn($users['openregister']);

		$reowner = $this->createMock(ObjectFileShareReowner::class);
		$reowner->method('reown')->willReturn(0);
		$reowner->method('hasShares')->willReturnCallback(fn (int $fileId): bool => in_array($fileId, $this->sharedIds, true));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->appConfigValues[$key]);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->appConfigValues[$key] = $value;
				return true;
			}
		);
		$appConfig->method('setValueBool')->willReturnCallback(
			function (string $app, string $key, bool $value): bool {
				$this->appConfigValues[$key] = $value;
				return true;
			}
		);

		$encryption = $this->createMock(IEncryptionManager::class);
		$encryption->method('isEnabled')->willReturnCallback(fn (): bool => $this->encrypted);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(fn (): string => $this->quota);

		return new ObjectFileMigration(new ObjectFileMigrationFiles($root, $userManager, $ownership, $reowner), new ObjectFileMigrationSettings($appConfig, $encryption, $config, new DocumentStore($appConfig, $root)), new NullLogger(), new ObjectFileMovePlanner($root, $userManager, $ownership, $encryption), new ObjectFileMoveAccountPreparer($config, $encryption, new NullLogger()));
	}//end migration()

	public function testAnIntakesAttachmentsMoveWithTheirIds(): void {
		$this->add('/alice/files/Open Registers', true);
		$registerId = $this->add('/alice/files/Open Registers/OpenConnector Register', true);
		$folderId = $this->add('/alice/files/Open Registers/OpenConnector Register/a184fccf', true);
		$photo = $this->add('/alice/files/Open Registers/OpenConnector Register/a184fccf/foto.jpg', false);
		$pdf = $this->add('/alice/files/Open Registers/OpenConnector Register/a184fccf/aanvraag.pdf', false);

		$tally = $this->migration()->run();

		$base = '/openregister/files/Open Registers/OpenConnector Register';
		$this->assertSame($registerId, $this->tree[$base]['id']);
		$this->assertSame($folderId, $this->tree[$base . '/a184fccf']['id']);
		$this->assertSame($photo, $this->tree[$base . '/a184fccf/foto.jpg']['id']);
		$this->assertSame($pdf, $this->tree[$base . '/a184fccf/aanvraag.pdf']['id']);
		$this->assertArrayNotHasKey('/alice/files/Open Registers', $this->tree);
		$this->assertSame(2, $tally['filesMoved']);
		$this->assertFalse($tally['refused']);
	}//end testAnIntakesAttachmentsMoveWithTheirIds()

	public function testTwoHomesForOneRegisterMergeAndAClashGetsASuffix(): void {
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/zaken', true);
		$this->add('/alice/files/Open Registers/zaken/o1', true);
		$aliceReport = $this->add('/alice/files/Open Registers/zaken/o1/report.pdf', false);
		$this->add('/bob/files/Open Registers', true);
		$this->add('/bob/files/Open Registers/zaken', true);
		$this->add('/bob/files/Open Registers/zaken/o1', true);
		$bobReport = $this->add('/bob/files/Open Registers/zaken/o1/report.pdf', false);
		$this->add('/bob/files/Open Registers/zaken/o2', true);
		$bobOther = $this->add('/bob/files/Open Registers/zaken/o2/brief.odt', false);

		$tally = $this->migration()->run();

		$base = '/openregister/files/Open Registers/zaken';
		$this->assertSame($aliceReport, $this->tree[$base . '/o1/report.pdf']['id']);
		$this->assertSame($bobReport, $this->tree[$base . '/o1/report (1).pdf']['id']);
		$this->assertSame($bobOther, $this->tree[$base . '/o2/brief.odt']['id']);
		$this->assertArrayNotHasKey('/bob/files/Open Registers', $this->tree);
		$this->assertSame(0, $tally['foldersLeft']);
	}//end testTwoHomesForOneRegisterMergeAndAClashGetsASuffix()

	/**
	 * One person's tree with one file, moved on the storage the test set up; the file id it had.
	 *
	 * @return int
	 */
	private function aliceReport(): int {
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/zaken', true);
		$this->add('/alice/files/Open Registers/zaken/o1', true);
		return $this->add('/alice/files/Open Registers/zaken/o1/report.pdf', false);
	}//end aliceReport()

	public function testS3PrimaryStorageMovesTheFilesWithTheirIds(): void {
		$this->local = false;
		$this->objectStore = true;
		$file = $this->aliceReport();

		$tally = $this->migration()->run();

		$this->assertFalse($tally['refused']);
		$this->assertSame(0, $tally['idsChanged']);
		$this->assertSame($file, $this->tree['/openregister/files/Open Registers/zaken/o1/report.pdf']['id']);
		$this->assertArrayNotHasKey('/alice/files/Open Registers', $this->tree);
		$this->assertTrue($this->appConfigValues[DocumentStore::MOVE_DONE_KEY]);
	}//end testS3PrimaryStorageMovesTheFilesWithTheirIds()

	public function testAnyOtherStorageMovesTheFilesWithTheirIds(): void {
		$this->local = false;
		$file = $this->aliceReport();

		$tally = $this->migration()->run();

		$this->assertFalse($tally['refused']);
		$this->assertSame($file, $this->tree['/openregister/files/Open Registers/zaken/o1/report.pdf']['id']);
		$this->assertArrayNotHasKey(ObjectFileMigration::REFUSAL_KEY, $this->appConfigValues);
	}//end testAnyOtherStorageMovesTheFilesWithTheirIds()

	public function testServerSideEncryptionMovesTheFilesWithTheirIds(): void {
		$this->encrypted = true;
		$file = $this->aliceReport();

		$tally = $this->migration()->run();

		$this->assertFalse($tally['refused']);
		$this->assertSame(1, $tally['filesMoved']);
		$this->assertSame($file, $this->tree['/openregister/files/Open Registers/zaken/o1/report.pdf']['id']);
	}//end testServerSideEncryptionMovesTheFilesWithTheirIds()

	public function testAMoveThatGivesNewIdsCountsThemAndReownsNoShareOnTheOldId(): void {
		$this->newIdsOnMove = true;
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/zaken', true);
		$this->aliceReport();
		$this->add('/alice/files/Open Registers/zaken/brief.odt', false);

		$tally = $this->migration()->run();

		$this->assertSame(2, $tally['filesMoved']);
		$this->assertSame(2, $tally['idsChanged']);
		$this->assertFalse($tally['refused']);
		$this->assertArrayHasKey('/openregister/files/Open Registers/zaken/o1/report.pdf', $this->tree);
	}//end testAMoveThatGivesNewIdsCountsThemAndReownsNoShareOnTheOldId()

	public function testAStorageThatCannotBeReadRefusesAndLeavesTheFiles(): void {
		$this->unreadable = true;
		$file = $this->aliceReport();

		$tally = $this->migration()->run();

		$this->assertTrue($tally['refused']);
		$this->assertSame($file, $this->tree['/alice/files/Open Registers/zaken/o1/report.pdf']['id']);
		$this->assertArrayNotHasKey('/openregister/files/Open Registers', $this->tree);
		$this->assertSame(ObjectFileMigration::REFUSAL_MESSAGE, $this->appConfigValues[ObjectFileMigration::REFUSAL_KEY]);
	}//end testAStorageThatCannotBeReadRefusesAndLeavesTheFiles()

	public function testTheDryRunCountsWhatWouldMoveAndMovesNothing(): void {
		$this->objectStore = true;
		$this->encrypted = true;
		$this->aliceReport();
		$this->add('/bob/files/Open Registers', true);
		$this->add('/bob/files/Open Registers/besluiten.pdf', false);
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/al-verplaatst.pdf', false);
		$before = $this->tree;

		$plan = $this->migration()->plan();

		$this->assertSame(['homes' => 2, 'folders' => 2, 'files' => 2, 'storages' => ['object store' => 2], 'encrypted' => true, 'unreadable' => 0], $plan);
		$this->assertSame($before, $this->tree);
		$this->assertSame([], $this->appConfigValues);
	}//end testTheDryRunCountsWhatWouldMoveAndMovesNothing()

	public function testTheDryRunCountsAHomeItCannotRead(): void {
		$this->unreadable = true;
		$this->aliceReport();

		$plan = $this->migration()->plan();

		$this->assertSame(['homes' => 0, 'folders' => 0, 'files' => 0, 'storages' => [], 'encrypted' => false, 'unreadable' => 1], $plan);
	}//end testTheDryRunCountsAHomeItCannotRead()

	public function testTheDryRunCountsAHomeWhoseTreeCannotBeListed(): void {
		$this->listingFails = true;
		$this->aliceReport();

		$plan = $this->migration()->plan();

		$this->assertSame(['homes' => 0, 'folders' => 0, 'files' => 0, 'storages' => [], 'encrypted' => false, 'unreadable' => 1], $plan);
	}//end testTheDryRunCountsAHomeWhoseTreeCannotBeListed()

	public function testAClashWithEveryNumberedNameGetsARandomSuffix(): void {
		$file = $this->aliceReport();
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/zaken', true);
		$this->add('/openregister/files/Open Registers/zaken/o1', true);
		$this->add('/openregister/files/Open Registers/zaken/o1/report.pdf', false);
		for ($i = 1; $i < 1000; $i++) {
			$this->add('/openregister/files/Open Registers/zaken/o1/report (' . $i . ').pdf', false);
		}

		$tally = $this->migration()->run();

		$moved = array_keys(array_filter($this->tree, static fn (array $entry): bool => $entry['id'] === $file));
		$this->assertCount(1, $moved);
		$this->assertMatchesRegularExpression('#^/openregister/files/Open Registers/zaken/o1/report \([0-9a-f]{8}\)\.pdf$#', $moved[0]);
		$this->assertFalse($tally['refused']);
	}//end testAClashWithEveryNumberedNameGetsARandomSuffix()

	public function testTheAccountGetsAnUnlimitedQuotaUnlessAnAdminSetOne(): void {
		$this->migration()->run();
		$this->assertSame('none', $this->quota);

		$this->quota = '5 GB';
		$this->migration()->run();
		$this->assertSame('5 GB', $this->quota);
	}//end testTheAccountGetsAnUnlimitedQuotaUnlessAnAdminSetOne()

	public function testASecondRunMovesOnlyWhatIsLeft(): void {
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/zaken', true);
		$this->add('/alice/files/Open Registers/zaken/o1', true);
		$this->add('/alice/files/Open Registers/zaken/o1/report.pdf', false);

		$this->migration()->run();
		$second = $this->migration()->run();

		$this->assertSame(0, $second['filesMoved']);
		$this->assertSame(0, $second['foldersMoved']);
	}//end testASecondRunMovesOnlyWhatIsLeft()

	public function testAFileWhereAFolderShouldMergeIsLeftAndTheRestMoves(): void {
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/zaken', false);
		$this->add('/alice/files/Open Registers', true);
		$zaken = $this->add('/alice/files/Open Registers/zaken', true);
		$this->add('/alice/files/Open Registers/zaken/o1', true);
		$this->add('/alice/files/Open Registers/besluiten', true);
		$this->add('/alice/files/Open Registers/besluiten/b1.pdf', false);
		$this->add('/bob/files/Open Registers', false);

		$tally = $this->migration()->run();

		$this->assertSame(['foldersMoved' => 1, 'filesMoved' => 1, 'sharesReowned' => 0, 'foldersLeft' => 1, 'refused' => false, 'idsChanged' => 0, 'alreadyMoved' => 0], $tally);
		$this->assertSame($zaken, $this->tree['/alice/files/Open Registers/zaken']['id']);
		$this->assertArrayHasKey('/openregister/files/Open Registers/besluiten/b1.pdf', $this->tree);
		$this->assertArrayHasKey('/bob/files/Open Registers', $this->tree);
	}//end testAFileWhereAFolderShouldMergeIsLeftAndTheRestMoves()

	public function testAClearRunForgetsAnEarlierRefusal(): void {
		$this->unreadable = true;
		$this->migration()->run();
		$this->assertSame(ObjectFileMigration::REFUSAL_MESSAGE, $this->appConfigValues[ObjectFileMigration::REFUSAL_KEY]);

		$this->unreadable = false;
		$tally = $this->migration()->run();

		$this->assertFalse($tally['refused']);
		$this->assertArrayNotHasKey(ObjectFileMigration::REFUSAL_KEY, $this->appConfigValues);
	}//end testAClearRunForgetsAnEarlierRefusal()

	public function testAClearRunMarksTheMoveDone(): void {
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/zaken', true);

		$this->migration()->run();

		$this->assertTrue($this->appConfigValues[DocumentStore::MOVE_DONE_KEY]);
	}//end testAClearRunMarksTheMoveDone()

	public function testAFolderLeftBehindKeepsTheMoveOpen(): void {
		$this->appConfigValues[DocumentStore::MOVE_DONE_KEY] = true;
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/zaken', false);
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/zaken', true);

		$tally = $this->migration()->run();

		$this->assertSame(1, $tally['foldersLeft']);
		$this->assertFalse($this->appConfigValues[DocumentStore::MOVE_DONE_KEY]);
	}//end testAFolderLeftBehindKeepsTheMoveOpen()

	public function testARefusedMoveIsNotDone(): void {
		$this->appConfigValues[DocumentStore::MOVE_DONE_KEY] = true;
		$this->unreadable = true;

		$this->migration()->run();

		$this->assertFalse($this->appConfigValues[DocumentStore::MOVE_DONE_KEY]);
	}//end testARefusedMoveIsNotDone()

	/**
	 * A free name keeps the extension after the counter; a dot-file and a name without a dot get the counter at the end.
	 *
	 * @return void
	 */
	/**
	 * An earlier, interrupted run left `OpenWoo.png` in the account; alice's copy is still in her home.
	 *
	 * @param string $sourceContent The content of the copy in alice's home.
	 *
	 * @return array{0: int, 1: int} The ids of the target file and of the source file.
	 */
	private function interruptedMove(string $sourceContent): array {
		$this->add('/openregister/files/Open Registers', true);
		$this->add('/openregister/files/Open Registers/woo', true);
		$this->add('/openregister/files/Open Registers/woo/o1', true);
		$target = $this->add('/openregister/files/Open Registers/woo/o1/OpenWoo.png', false, null, 'png bytes');
		$this->add('/alice/files/Open Registers', true);
		$this->add('/alice/files/Open Registers/woo', true);
		$this->add('/alice/files/Open Registers/woo/o1', true);
		$source = $this->add('/alice/files/Open Registers/woo/o1/OpenWoo.png', false, null, $sourceContent);
		return [$target, $source];
	}//end interruptedMove()

	public function testAFileAnEarlierRunAlreadyMovedIsNotCopiedAgain(): void {
		[$target] = $this->interruptedMove('png bytes');

		$tally = $this->migration()->run();

		$base = '/openregister/files/Open Registers/woo/o1';
		$this->assertSame($target, $this->tree[$base . '/OpenWoo.png']['id']);
		$this->assertArrayNotHasKey($base . '/OpenWoo (1).png', $this->tree);
		$this->assertArrayNotHasKey('/alice/files/Open Registers', $this->tree, 'the source copy is removed, and its emptied folders with it');
		$this->assertSame(1, $tally['alreadyMoved']);
		$this->assertSame(0, $tally['filesMoved']);
		$this->assertSame(0, $tally['foldersLeft']);
		$this->assertSame(1, $tally['idsChanged'], 'the copy the interrupted run made has a new id, which is counted and logged');
	}//end testAFileAnEarlierRunAlreadyMovedIsNotCopiedAgain()

	public function testADifferentFileWithTheSameNameIsMovedUnderASuffix(): void {
		[, $source] = $this->interruptedMove('other png bytes');

		$tally = $this->migration()->run();

		$base = '/openregister/files/Open Registers/woo/o1';
		$this->assertSame($source, $this->tree[$base . '/OpenWoo (1).png']['id']);
		$this->assertSame(0, $tally['alreadyMoved']);
		$this->assertSame(1, $tally['filesMoved']);
	}//end testADifferentFileWithTheSameNameIsMovedUnderASuffix()

	public function testASameSizedFileWithOtherContentIsMovedUnderASuffix(): void {
		[, $source] = $this->interruptedMove('pnG bytes');

		$tally = $this->migration()->run();

		$this->assertSame($source, $this->tree['/openregister/files/Open Registers/woo/o1/OpenWoo (1).png']['id']);
		$this->assertSame(0, $tally['alreadyMoved']);
	}//end testASameSizedFileWithOtherContentIsMovedUnderASuffix()

	public function testASharedSourceIsMovedUnderASuffixSoItsSharesMoveWithIt(): void {
		[, $source] = $this->interruptedMove('png bytes');
		$this->sharedIds = [$source];

		$tally = $this->migration()->run();

		$this->assertSame($source, $this->tree['/openregister/files/Open Registers/woo/o1/OpenWoo (1).png']['id']);
		$this->assertSame(0, $tally['alreadyMoved']);
		$this->assertSame(1, $tally['filesMoved']);
	}//end testASharedSourceIsMovedUnderASuffixSoItsSharesMoveWithIt()

	public function testAFileWhoseContentCannotBeComparedIsMovedAndNeverRemoved(): void {
		[$target, $source] = $this->interruptedMove('png bytes');
		$this->tree['/openregister/files/Open Registers/woo/o1/OpenWoo.png']['unreadable'] = true;

		$tally = $this->migration()->run();

		$base = '/openregister/files/Open Registers/woo/o1';
		$this->assertSame($target, $this->tree[$base . '/OpenWoo.png']['id']);
		$this->assertSame($source, $this->tree[$base . '/OpenWoo (1).png']['id']);
		$this->assertSame(0, $tally['alreadyMoved']);
		$this->assertSame(1, $tally['filesMoved']);
	}//end testAFileWhoseContentCannotBeComparedIsMovedAndNeverRemoved()

	public function testFreeNamePutsTheCounterBeforeTheExtension(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('nodeExists')->willReturnCallback(
			static fn (string $name): bool => in_array($name, ['report.pdf', '.env', 'notes', 'a.tar.gz'], true)
		);

		$clash = new ObjectFileNameClash();

		$this->assertSame('report (1).pdf', $clash->freeName($folder, 'report.pdf'));
		$this->assertSame('.env (1)', $clash->freeName($folder, '.env'));
		$this->assertSame('notes (1)', $clash->freeName($folder, 'notes'));
		$this->assertSame('a.tar (1).gz', $clash->freeName($folder, 'a.tar.gz'));
		$this->assertSame('free.txt', $clash->freeName($folder, 'free.txt'));
	}//end testFreeNamePutsTheCounterBeforeTheExtension()
}//end class
