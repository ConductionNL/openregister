<?php

/**
 * The dry run of the object file move: what a run would move, without moving anything.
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
use OCP\IUser;
use OCP\IUserManager;
use Throwable;

/**
 * Counts the managed trees still in people's homes, and finds them for the move.
 *
 * {@see ObjectFileMigration} runs the move; this class answers what a run would
 * do now and on which storage each home is, and finds a person's managed tree.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileMovePlanner {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder                   $rootFolder        The file tree.
	 * @param IUserManager                  $userManager       Walks the people whose homes may hold managed folders.
	 * @param FileOwnershipHandlerInterface $ownership         Resolves the openregister account.
	 * @param IEncryptionManager            $encryptionManager Tells whether server-side encryption is on.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IUserManager $userManager,
		private readonly FileOwnershipHandlerInterface $ownership,
		private readonly IEncryptionManager $encryptionManager,
	) {
	}//end __construct()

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
		$plan      = $this->emptyPlan();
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
	 * A plan that has counted nothing yet.
	 *
	 * @return array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int}
	 */
	private function emptyPlan(): array {
		return [
			'homes'      => 0,
			'folders'    => 0,
			'files'      => 0,
			'storages'   => [],
			'encrypted'  => $this->encryptionManager->isEnabled() === true,
			'unreadable' => 0,
		];
	}//end emptyPlan()

	/**
	 * One person's `Open Registers` folder; null when they have none, it is not a folder, or it cannot be read.
	 *
	 * @param string $uid The person.
	 *
	 * @return Folder|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function managedTreeOf(string $uid): ?Folder {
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
	 * Which kind of storage holds a node: local, object store or other; null when it cannot be read.
	 *
	 * @param Node $node The node.
	 *
	 * @return string|null The kind.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function storageKind(Node $node): ?string {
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
}//end class
