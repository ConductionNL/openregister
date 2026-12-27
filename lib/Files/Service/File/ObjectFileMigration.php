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
use OCP\Encryption\IManager as IEncryptionManager;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IAppConfig;
use OCP\IConfig;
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
 * - {@see plan()} is the dry run: what a run would move, and on which storage.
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
	 * The file tree.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * Walks the people whose homes may hold managed folders.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Resolves the openregister account.
	 *
	 * @var FileOwnershipHandlerInterface
	 */
	private readonly FileOwnershipHandlerInterface $ownership;

	/**
	 * Re-owns the shares of moved files.
	 *
	 * @var ObjectFileShareReowner
	 */
	private readonly ObjectFileShareReowner $shareReowner;

	/**
	 * Recognises a file an earlier, interrupted run already moved.
	 *
	 * @var ObjectFileMovedCopy
	 */
	private readonly ObjectFileMovedCopy $movedCopy;

	/**
	 * Keeps the refusal message for the admin.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Tells whether server-side encryption is on.
	 *
	 * @var IEncryptionManager
	 */
	private readonly IEncryptionManager $encryptionManager;

	/**
	 * Records every folder left behind.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Reads whether an admin set the account's quota.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * Names the configured root of the managed document store.
	 *
	 * @var DocumentStoreInterface
	 */
	private readonly DocumentStoreInterface $documentStore;

	/**
	 * Constructor.
	 *
	 * @param ObjectFileMigrationFiles    $files    The file tree, the user manager, the openregister account and the share re-owner
	 * @param ObjectFileMigrationSettings $settings The app config, the server config, the encryption manager and the document store
	 * @param LoggerInterface             $logger   Records every folder left behind.
	 */
	public function __construct(
		ObjectFileMigrationFiles $files,
		ObjectFileMigrationSettings $settings,
		LoggerInterface $logger,
	) {
		$this->rootFolder = $files->rootFolder;
		$this->userManager = $files->userManager;
		$this->ownership = $files->ownership;
		$this->shareReowner = $files->shareReowner;
		$this->appConfig = $settings->appConfig;
		$this->encryptionManager = $settings->encryptionManager;
		$this->logger = $logger;
		$this->config = $settings->config;
		$this->documentStore = $settings->documentStore;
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

		$account = $this->ownership->getUser();
		$this->ensureUnlimitedQuota(account: $account);
		$this->noteEncryption();

		$systemHome = $this->rootFolder->getUserFolder($account->getUID());
		if ($this->storageKind(node: $systemHome) === null) {
			return $this->refuse(reason: 'the storage of the openregister home cannot be read');
		}

		$this->moveEveryHome(systemUid: $account->getUID(), systemHome: $systemHome);
		$this->recordOutcome();

		return $this->tally;
	}//end run()

	/**
	 * Log that moved files are re-encrypted, when server-side encryption is on.
	 *
	 * @return void
	 */
	private function noteEncryption(): void {
		if ($this->encryptionManager->isEnabled() === true) {
			$this->logger->info(
				message: '[ObjectFileMigration] Server-side encryption is on: moved files are re-encrypted for the openregister account.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end noteEncryption()

	/**
	 * Move the managed tree of every person other than the openregister account.
	 *
	 * @param string $systemUid  The openregister account.
	 * @param Folder $systemHome The openregister account's home.
	 *
	 * @return void
	 */
	private function moveEveryHome(string $systemUid, Folder $systemHome): void {
		$this->userManager->callForSeenUsers(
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
			$this->appConfig->deleteKey('openregister', self::REFUSAL_KEY);
		}

		// Done once nothing was left and no home was refused: managed paths then narrow to the openregister home.
		$done = ($this->tally['foldersLeft'] + (int)$this->tally['refused']) === 0;
		$this->appConfig->setValueBool('openregister', DocumentStoreInterface::MOVE_DONE_KEY, $done);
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
		$source = $this->managedTreeOf(uid: $uid);
		if ($source === null) {
			return;
		}

		if ($this->storageKind(node: $source) === null) {
			$this->tally['foldersLeft']++;
			$this->refuse(reason: 'the storage of the home of ' . $uid . ' cannot be read');
			return;
		}

		// A person's legacy tree was always made under the default root, so that
		// is where it is looked for (below); it lands under the configured root.
		$root = $this->documentStore->root();
		$target = $this->folderIn(parent: $systemHome, name: $root);
		$this->mergeInto(source: $source, target: $target);
		$this->removeIfEmpty(folder: $source);
	}//end moveHome()

	/**
	 * One person's `Open Registers` folder; null when they have none, it is not a folder, or it cannot be read.
	 *
	 * @param string $uid The person.
	 *
	 * @return Folder|null
	 */
	private function managedTreeOf(string $uid): ?Folder {
		try {
			$home = $this->rootFolder->getUserFolder($uid);
			if ($home->nodeExists(DocumentStoreInterface::DEFAULT_ROOT) === false) {
				return null;
			}

			$source = $home->get(DocumentStoreInterface::DEFAULT_ROOT);
		} catch (Throwable $e) {
			return null;
		}

		if ($source instanceof Folder === false) {
			return null;
		}

		return $source;
	}//end managedTreeOf()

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

			$name = $this->freeName(folder: $target, desired: $file->getName());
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
	 * A name not yet taken in a folder: `name.ext`, then `name (1).ext`, and so on.
	 *
	 * @param Folder $folder  The folder.
	 * @param string $desired The name wanted.
	 *
	 * @return string A free name.
	 */
	private function freeName(Folder $folder, string $desired): string {
		if ($folder->nodeExists($desired) === false) {
			return $desired;
		}

		[$base, $extension] = self::splitExtension(name: $desired);
		for ($i = 1; $i < 1000; $i++) {
			$candidate = $base . ' (' . $i . ')' . $extension;
			if ($folder->nodeExists($candidate) === false) {
				return $candidate;
			}
		}

		return $base . ' (' . bin2hex(random_bytes(4)) . ')' . $extension;
	}//end freeName()

	/**
	 * A file name split into its base and its extension (with the dot); a leading dot is part of the base.
	 *
	 * @param string $name The file name.
	 *
	 * @return array{0: string, 1: string} Base, extension.
	 */
	private static function splitExtension(string $name): array {
		$dot = strrpos($name, '.');
		if ($dot === false || $dot === 0) {
			return [$name, ''];
		}

		return [substr($name, 0, $dot), substr($name, $dot)];
	}//end splitExtension()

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

		$owner = $this->ownership->getUser()->getUID();
		$this->tally['sharesReowned'] += $this->shareReowner->reown(fileIds: $fileIds, owner: $owner);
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
	 * Counts the managed trees still in people's homes, the folders and files
	 * under them, and the storage each home is on.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function plan(): array {
		$plan = [
			'homes'      => 0,
			'folders'    => 0,
			'files'      => 0,
			'storages'   => [],
			'encrypted'  => $this->encryptionManager->isEnabled() === true,
			'unreadable' => 0,
		];
		$systemUid = $this->ownership->getUser()->getUID();

		$this->userManager->callForSeenUsers(
			function (IUser $user) use ($systemUid, &$plan): bool {
				if ($user->getUID() !== $systemUid) {
					$plan = $this->planHome(plan: $plan, uid: $user->getUID());
				}

				return true;
			}
		);

		ksort($plan['storages']);
		return $plan;
	}//end plan()

	/**
	 * Add one person's managed tree to the dry run.
	 *
	 * @param array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int} $plan The dry run so far.
	 * @param string                                                                                                     $uid  The person.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 */
	private function planHome(array $plan, string $uid): array {
		$source = $this->managedTreeOf(uid: $uid);
		if ($source === null) {
			return $plan;
		}

		$measured = $this->measure(source: $source);
		if ($measured === null) {
			$plan['unreadable']++;
			return $plan;
		}

		return self::withHome(plan: $plan, measured: $measured);
	}//end planHome()

	/**
	 * The dry run with one readable home counted in.
	 *
	 * @param array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int} $plan     The dry run so far.
	 * @param array{0: string, 1: int, 2: int}                                                                            $measured Kind, folders, files.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 */
	private static function withHome(array $plan, array $measured): array {
		[$kind, $folders, $files] = $measured;
		$plan['homes']++;
		$plan['folders'] += $folders;
		$plan['files'] += $files;
		$plan['storages'][$kind] = ($plan['storages'][$kind] ?? 0) + 1;
		return $plan;
	}//end withHome()

	/**
	 * The storage kind of a managed tree and the folders and files under it; null when it cannot be read.
	 *
	 * @param Folder $source The managed tree.
	 *
	 * @return array{0: string, 1: int, 2: int}|null Kind, folders, files.
	 */
	private function measure(Folder $source): ?array {
		$kind = $this->storageKind(node: $source);
		if ($kind === null) {
			return null;
		}

		try {
			return [$kind, ...$this->countIn(folder: $source)];
		} catch (Throwable $e) {
			return null;
		}
	}//end measure()

	/**
	 * The folders and files under a folder.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return array{0: int, 1: int} Folders, files.
	 */
	private function countIn(Folder $folder): array {
		$folders = 0;
		$files = 0;
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof Folder) {
				[$subFolders, $subFiles] = $this->countIn(folder: $child);
				$folders += 1 + $subFolders;
				$files += $subFiles;
				continue;
			}

			$files++;
		}

		return [$folders, $files];
	}//end countIn()

	/**
	 * Which kind of storage holds a node: local, object store or other; null when it cannot be read.
	 *
	 * @param Node $node The node.
	 *
	 * @return string|null The kind.
	 */
	private function storageKind(Node $node): ?string {
		try {
			$storage = $node->getStorage();
			if ($storage->instanceOfStorage('OC\\Files\\ObjectStore\\ObjectStoreStorage') === true) {
				return 'object store';
			}

			if ($storage->isLocal() === true) {
				return 'local';
			}

			return 'other';
		} catch (Throwable $e) {
			return null;
		}
	}//end storageKind()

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
		$this->appConfig->setValueString('openregister', self::REFUSAL_KEY, self::REFUSAL_MESSAGE);
		$this->appConfig->setValueBool('openregister', DocumentStoreInterface::MOVE_DONE_KEY, false);
		$this->logger->warning(
			message: '[ObjectFileMigration] ' . self::REFUSAL_MESSAGE . ' Reason: ' . $reason,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $this->tally;
	}//end refuse()

	/**
	 * Give the openregister account an unlimited quota, unless an admin set one.
	 *
	 * @param IUser $account The openregister account.
	 *
	 * @return void
	 */
	private function ensureUnlimitedQuota(IUser $account): void {
		try {
			// The raw value: IUser::getQuota() resolves `default` to the
			// instance default, which would hide whether an admin set one.
			if ($this->config->getUserValue($account->getUID(), 'files', 'quota', 'default') === 'default') {
				$account->setQuota('none');
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ObjectFileMigration] Could not set the openregister quota: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end ensureUnlimitedQuota()
}//end class
