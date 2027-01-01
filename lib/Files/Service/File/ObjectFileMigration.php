<?php

/**
 * Moves managed folders from people's homes into the openregister account's home.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Core\DocumentStoreInterface;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The move behind the upgrade step and its `occ` command.
 *
 * Before object-files-follow-object-access, an object's folder was made in the
 * home of whoever saved first, so nobody else could reach its files. This
 * moves every `Open Registers` tree found in a person's home into the
 * openregister account's home.
 *
 * - The move is a Nextcloud rename. On local storage it keeps every file id
 *   and folder id, so the ids stored on registers and objects keep resolving.
 * - Two homes may hold a folder for the same register. The trees are merged,
 *   and a file name that clashes gets a numeric suffix rather than replacing
 *   the other file.
 * - Shares on moved files (links and shares with people) are re-owned to the openregister
 *   account, so links and shares with people keep working.
 * - Nothing is ever deleted except a folder this step has just emptied, and a
 *   source file whose exact copy an earlier, interrupted run already moved
 *   (same name, size and content hash, and no shares of its own); it is
 *   counted as already moved instead of landing a second time as `name (1).ext`.
 * - Anything it cannot move stays where it is and is counted. A later run
 *   moves only what is left.
 * - Any storage. The move goes through the Files API (a View rename), which
 *   moves across storages: on S3 primary storage the object stays and only its
 *   cache entry moves, and with server-side encryption the file is re-encrypted
 *   for the openregister account. Nextcloud moves the cache entry in place, so
 *   the file id survives; a move that still yields a new id is counted and
 *   logged with both ids, so a stored reference can be repaired by hand.
 * - Only a storage it cannot read at all refuses the run, and says why.
 * - {@see ObjectFileMovePlanner::plan()} is the dry run: what a run would move, and on which storage.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileMigration {

	/**
	 * The app config key the refusal message is kept under, for the admin.
	 *
	 * @var string
	 */
	public const REFUSAL_KEY = 'object_files_move_refused';

	/**
	 * What the admin is told when the storage is not local.
	 *
	 * @var string
	 */
	public const REFUSAL_MESSAGE = 'OpenRegister did not move object files: it could not read the storage that holds them. '
		. 'Files stay where they are.';

	/**
	 * The counts a run starts from.
	 *
	 * @var array{foldersMoved: int, filesMoved: int, sharesReowned: int, foldersLeft: int, refused: bool, idsChanged: int,
	 *     alreadyMoved: int}
	 */
	private const EMPTY_TALLY = [
		'foldersMoved' => 0,
		'filesMoved' => 0,
		'sharesReowned' => 0,
		'foldersLeft' => 0,
		'refused' => false,
		'idsChanged' => 0,
		'alreadyMoved' => 0,
	];

	/**
	 * Counts of the current run.
	 *
	 * @var array{foldersMoved: int, filesMoved: int, sharesReowned: int, foldersLeft: int, refused: bool, idsChanged: int,
	 *     alreadyMoved: int}
	 */
	private array $tally = self::EMPTY_TALLY;

	/**
	 * Recognises a file an earlier, interrupted run already moved.
	 *
	 * @var ObjectFileMovedCopy
	 */
	private readonly ObjectFileMovedCopy $movedCopy;

	/**
	 * Records every folder left behind.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Sets the quota of the openregister account and notes encryption.
	 *
	 * @var ObjectFileMoveAccountPreparer
	 */
	private readonly ObjectFileMoveAccountPreparer $accountPreparer;

	/**
	 * Finds the managed trees and answers the dry run.
	 *
	 * @var ObjectFileMovePlanner
	 */
	private readonly ObjectFileMovePlanner $planner;

	/**
	 * Picks a free name when two homes hold a file of the same name. It holds no state, so the migration builds it itself.
	 *
	 * @var ObjectFileNameClash
	 */
	private readonly ObjectFileNameClash $nameClash;

	/**
	 * The file tree, user manager, openregister account and share re-owner.
	 *
	 * @var ObjectFileMigrationFiles
	 */
	private readonly ObjectFileMigrationFiles $files;

	/**
	 * The app config and the document store.
	 *
	 * @var ObjectFileMigrationSettings
	 */
	private readonly ObjectFileMigrationSettings $settings;

	/**
	 * Constructor.
	 *
	 * @param ObjectFileMigrationFiles    $files    The file tree, the user manager, the openregister account and the share re-owner
	 * @param ObjectFileMigrationSettings $settings The app config, the server config, the encryption manager and the document store
	 * @param LoggerInterface             $logger   Records every folder left behind.
	 * @param ObjectFileMovePlanner       $planner  Finds the managed trees and answers the dry run.
	 * @param ObjectFileMoveAccountPreparer $accountPreparer Sets the quota of the openregister account and notes encryption.
	 */
	public function __construct(
		ObjectFileMigrationFiles $files,
		ObjectFileMigrationSettings $settings,
		LoggerInterface $logger,
		ObjectFileMovePlanner $planner,
		ObjectFileMoveAccountPreparer $accountPreparer,
	) {
		$this->nameClash = new ObjectFileNameClash();
		$this->accountPreparer = $accountPreparer;
		$this->planner = $planner;
		$this->files = $files;
		$this->settings = $settings;
		$this->logger = $logger;
		$this->movedCopy = new ObjectFileMovedCopy(shareReowner: $files->shareReowner, logger: $logger);
	}//end __construct()

	/**
	 * Move every managed tree out of people's homes.
	 *
	 * @return array{foldersMoved: int, filesMoved: int, sharesReowned: int, foldersLeft: int, refused: bool, idsChanged: int,
	 *     alreadyMoved: int}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function run(): array {
		$this->tally = self::EMPTY_TALLY;

		$account = $this->files->ownership->getUser();
		$this->accountPreparer->prepare(account: $account);

		$systemHome = $this->files->rootFolder->getUserFolder($account->getUID());
		if ($this->planner->storageKind(node: $systemHome) === null) {
			return $this->refuse(reason: 'the storage of the openregister home cannot be read');
		}

		$this->moveEveryHome(systemUid: $account->getUID(), systemHome: $systemHome);
		$this->recordOutcome();

		return $this->tally;
	}//end run()

	/**
	 * Move the managed tree of every person other than the openregister account.
	 *
	 * @param string $systemUid  The openregister account.
	 * @param Folder $systemHome The openregister account's home.
	 *
	 * @return void
	 */
	private function moveEveryHome(string $systemUid, Folder $systemHome): void {
		$this->files->userManager->callForSeenUsers(
			function (IUser $user) use ($systemUid, $systemHome): bool {
				if ($user->getUID() !== $systemUid) {
					$this->moveHome(uid: $user->getUID(), systemHome: $systemHome);
				}

				return true;
			}
		);
	}//end moveEveryHome()

	/**
	 * Clear a stale refusal and record whether the move is done.
	 *
	 * @return void
	 */
	private function recordOutcome(): void {
		if ($this->tally['refused'] === false) {
			$this->settings->appConfig->deleteKey('openregister', self::REFUSAL_KEY);
		}

		// Done once nothing was left and no home was refused: managed paths then narrow to the openregister home.
		$done = ($this->tally['foldersLeft'] + (int)$this->tally['refused']) === 0;
		$this->settings->appConfig->setValueBool('openregister', DocumentStoreInterface::MOVE_DONE_KEY, $done);
	}//end recordOutcome()

	/**
	 * Move one person's `Open Registers` tree.
	 *
	 * @param string $uid        The person.
	 * @param Folder $systemHome The openregister account's home.
	 *
	 * @return void
	 */
	private function moveHome(string $uid, Folder $systemHome): void {
		$source = $this->planner->managedTreeOf(uid: $uid);
		if ($source === null) {
			return;
		}

		if ($this->planner->storageKind(node: $source) === null) {
			$this->tally['foldersLeft']++;
			$this->refuse(reason: 'the storage of the home of ' . $uid . ' cannot be read');
			return;
		}

		// A person's legacy tree was always made under the default root, so that
		// is where it is looked for (below); it lands under the configured root.
		$root = $this->settings->documentStore->root();
		$target = $this->folderIn(parent: $systemHome, name: $root);
		$this->mergeInto(source: $source, target: $target);
		$this->removeIfEmpty(folder: $source);
	}//end moveHome()

	/**
	 * Move a folder into a target parent, merging with a folder of the same name.
	 *
	 * @param Folder $node         The folder to move.
	 * @param Folder $targetParent Where it goes.
	 *
	 * @return void
	 */
	private function moveFolder(Folder $node, Folder $targetParent): void {
		$name = $node->getName();

		try {
			if ($targetParent->nodeExists($name) === false) {
				$this->moveWhole(node: $node, targetParent: $targetParent);
				return;
			}

			$existing = $targetParent->get($name);
		} catch (Throwable $e) {
			$this->leave(node: $node, error: $e);
			return;
		}

		$this->mergeWith(node: $node, existing: $existing);
	}//end moveFolder()

	/**
	 * Merge a folder into the node of the same name its target already holds.
	 *
	 * @param Folder $node     The folder to move.
	 * @param Node   $existing What the target holds under its name.
	 *
	 * @return void
	 */
	private function mergeWith(Folder $node, Node $existing): void {
		if ($existing instanceof Folder === false) {
			$this->leave(node: $node, error: null);
			return;
		}

		$this->mergeInto(source: $node, target: $existing);
		$this->removeIfEmpty(folder: $node);
	}//end mergeWith()

	/**
	 * Move a folder whose name is free in the target parent, with all it holds, and re-own its shares.
	 *
	 * @param Folder $node         The folder to move.
	 * @param Folder $targetParent Where it goes.
	 *
	 * @return void
	 */
	private function moveWhole(Folder $node, Folder $targetParent): void {
		$fileIds = $this->fileIdsIn(node: $node);
		$moved = $node->move($targetParent->getPath() . '/' . $node->getName());
		$this->tally['foldersMoved']++;
		$this->tally['filesMoved'] += count($fileIds);

		if ($moved instanceof Folder) {
			$kept = $this->fileIdsIn(node: $moved);
			$lost = array_values(array_diff($fileIds, $kept));
			if ($lost !== []) {
				$this->idsChanged(path: $moved->getPath(), old: $lost, new: array_values(array_diff($kept, $fileIds)));
			}

			$fileIds = array_values(array_intersect($fileIds, $kept));
		}

		$this->reownShares(fileIds: $fileIds);
	}//end moveWhole()

	/**
	 * Move every child of a folder into a target folder.
	 *
	 * @param Folder $source The folder whose children move.
	 * @param Folder $target The folder they move into.
	 *
	 * @return void
	 */
	private function mergeInto(Folder $source, Folder $target): void {
		try {
			$children = $source->getDirectoryListing();
		} catch (Throwable $e) {
			$this->leave(node: $source, error: $e);
			return;
		}

		foreach ($children as $child) {
			if ($child instanceof Folder) {
				$this->moveFolder(node: $child, targetParent: $target);
				continue;
			}

			$this->moveFile(file: $child, target: $target);
		}
	}//end mergeInto()

	/**
	 * Move one file into a folder, with a numeric suffix when the name is taken.
	 *
	 * A file an earlier, interrupted run already moved (the target holds the
	 * same name with the same size and content, and the source has no shares)
	 * is removed from the source and counted as already moved instead.
	 *
	 * @param Node   $file   The file.
	 * @param Folder $target The folder it moves into.
	 *
	 * @return void
	 */
	private function moveFile(Node $file, Folder $target): void {
		try {
			if ($this->movedCopy->isMovedCopy(file: $file, target: $target) === true) {
				$this->removeMovedCopy(file: $file, target: $target);
				return;
			}

			$name = $this->nameClash->freeName(folder: $target, desired: $file->getName());
			$fileId = (int)$file->getId();
			$moved = $file->move($target->getPath() . '/' . $name);
			$this->tally['filesMoved']++;
			$this->afterFileMove(moved: $moved, fileId: $fileId);
		} catch (Throwable $e) {
			$this->leave(node: $file, error: $e);
		}
	}//end moveFile()

	/**
	 * Remove a source file whose exact copy an earlier run already moved, and count it.
	 *
	 * The interrupted run copied the file without finishing its bookkeeping, so the
	 * copy's new file id is logged and counted here, as a move under a new id is.
	 *
	 * @param Node   $file   The source file.
	 * @param Folder $target The folder that holds its copy.
	 *
	 * @return void
	 */
	private function removeMovedCopy(Node $file, Folder $target): void {
		$copy   = $target->get($file->getName());
		$fileId = (int)$file->getId();
		$file->delete();
		$this->tally['alreadyMoved']++;
		$this->afterFileMove(moved: $copy, fileId: $fileId);
	}//end removeMovedCopy()

	/**
	 * Re-own the shares of a moved file, or record that the storage gave it a new id.
	 *
	 * @param Node $moved  The file where it landed.
	 * @param int  $fileId The id it had before the move.
	 *
	 * @return void
	 */
	private function afterFileMove(Node $moved, int $fileId): void {
		$newId = (int)$moved->getId();
		if ($newId !== $fileId) {
			$this->idsChanged(path: $moved->getPath(), old: [$fileId], new: [$newId]);
			return;
		}

		$this->reownShares(fileIds: [$fileId]);
	}//end afterFileMove()

	/**
	 * A child folder, made when it is missing.
	 *
	 * @param Folder $parent The parent.
	 * @param string $name   The child name.
	 *
	 * @return Folder The child folder.
	 */
	private function folderIn(Folder $parent, string $name): Folder {
		if ($parent->nodeExists($name) === true) {
			$node = $parent->get($name);
			if ($node instanceof Folder) {
				return $node;
			}
		}

		return $parent->newFolder($name);
	}//end folderIn()

	/**
	 * The ids of every file under a folder.
	 *
	 * @param Folder $node The folder.
	 *
	 * @return array<int, int> File ids.
	 */
	private function fileIdsIn(Folder $node): array {
		$ids = [];
		foreach ($node->getDirectoryListing() as $child) {
			if ($child instanceof Folder) {
				$ids = array_merge($ids, $this->fileIdsIn(node: $child));
				continue;
			}

			$ids[] = (int)$child->getId();
		}

		return $ids;
	}//end fileIdsIn()

	/**
	 * Point the shares of moved files at the openregister account.
	 *
	 * @param array<int, int> $fileIds The moved files.
	 *
	 * @return void
	 */
	private function reownShares(array $fileIds): void {
		if ($fileIds === []) {
			return;
		}

		$owner = $this->files->ownership->getUser()->getUID();
		$this->tally['sharesReowned'] += $this->files->shareReowner->reown(fileIds: $fileIds, owner: $owner);
	}//end reownShares()

	/**
	 * Remove a folder this step has just emptied.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return void
	 */
	private function removeIfEmpty(Folder $folder): void {
		try {
			if ($folder->getDirectoryListing() === []) {
				$folder->delete();
			}
		} catch (Throwable $e) {
			$this->logger->info(
				message: '[ObjectFileMigration] Kept an emptied folder: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end removeIfEmpty()

	/**
	 * Count and log a node left where it is.
	 *
	 * @param Node           $node  The node.
	 * @param Throwable|null $error Why, when known.
	 *
	 * @return void
	 */
	private function leave(Node $node, ?Throwable $error): void {
		$this->tally['foldersLeft']++;

		$path = '';
		try {
			$path = $node->getPath();
		} catch (Throwable $e) {
			$path = '(unknown path)';
		}

		$this->logger->warning(
			message: '[ObjectFileMigration] Left ' . $path . ' where it is: ' . ($error?->getMessage() ?? 'a node of another kind holds its name'),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end leave()

	/**
	 * Count and log files that came out of a move under a new id.
	 *
	 * @param string          $path Where they landed.
	 * @param array<int, int> $old  The ids they had.
	 * @param array<int, int> $new  The ids they have now, as far as known.
	 *
	 * @return void
	 */
	private function idsChanged(string $path, array $old, array $new): void {
		$this->tally['idsChanged'] += count($old);
		$newIds = 'unknown ids';
		if ($new !== []) {
			$newIds = implode(',', $new);
		}

		$this->logger->warning(
			message: '[ObjectFileMigration] Moved ' . $path . ' but the storage gave it new file ids: '
				. implode(',', $old) . ' became ' . $newIds . '. References to the old ids need repair.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end idsChanged()

	/**
	 * What a run would do now, without moving anything: the dry run.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function plan(): array {
		return $this->planner->plan();
	}//end plan()

	/**
	 * Refuse the move, and tell the admin why.
	 *
	 * @param string $reason The reason, for the log.
	 *
	 * @return array{foldersMoved: int, filesMoved: int, sharesReowned: int, foldersLeft: int, refused: bool, idsChanged: int,
	 *     alreadyMoved: int}
	 */
	private function refuse(string $reason): array {
		$this->tally['refused'] = true;
		$this->settings->appConfig->setValueString('openregister', self::REFUSAL_KEY, self::REFUSAL_MESSAGE);
		$this->settings->appConfig->setValueBool('openregister', DocumentStoreInterface::MOVE_DONE_KEY, false);
		$this->logger->warning(
			message: '[ObjectFileMigration] ' . self::REFUSAL_MESSAGE . ' Reason: ' . $reason,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $this->tally;
	}//end refuse()
}//end class
