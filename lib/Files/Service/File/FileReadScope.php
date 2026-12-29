<?php

/**
 * FileReadScope: which file-search hits the signed-in caller may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\File
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Core\ReadableFileHitsInterface;
use OCA\OpenRegister\Service\FileReaderInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Narrows file-search hits to the files the caller can open in Nextcloud.
 *
 * The chunk store and the vector store hold the extracted TEXT of every indexed
 * file, keyed by the Nextcloud file id, with no notion of who may read it. A
 * search that returns chunk text is therefore a read of the file, and it is
 * answered by the question Nextcloud itself asks: does this file id resolve in
 * the caller's own file tree (owned, shared with them, or in a group folder
 * they are in)? A hit that does not resolve is left out (openregister#4097).
 *
 * Every unknown answers no: no caller, an id that is not a file id, a hit that
 * is not a file, and a lookup that throws all drop the hit. The file-search
 * endpoints serve files only, so an object hit that reaches them is dropped as
 * well rather than served without the object's own read check.
 *
 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md
 * @spec openspec/specs/file-actions/spec.md
 */
class FileReadScope implements ReadableFileHitsInterface {

	/**
	 * Wire the file tree and the session.
	 *
	 * @param FileReadScopeTree        $tree        The Nextcloud file tree and the signed-in caller.
	 * @param FileReadScopeRules       $rules       The object read rule for an object's file and the restriction guard, each nullable.
	 * @param LoggerInterface          $logger      Logs a lookup that failed, at debug level.
	 * @param FileReaderInterface|null $fileService Finds an object's file in the openregister account's home.
	 */
	public function __construct(
		private readonly FileReadScopeTree $tree,
		private readonly FileReadScopeRules $rules,
		private readonly LoggerInterface $logger,
		private readonly ?FileReaderInterface $fileService = null,
	) {
	}//end __construct()

	/**
	 * Keep only the file hits the caller may read, in their original order.
	 *
	 * @param array<int, array<string, mixed>> $results Hits carrying `entity_type` and `entity_id`.
	 *
	 * @return array<int, array<string, mixed>> The readable hits.
	 *
	 * @spec openspec/changes/archive/2026-10-05-hybrid-document-search/tasks.md
	 */
	#[\Override]
	public function readableResults(array $results): array {
		if ($results === []) {
			return [];
		}

		$userFolder = $this->callerFolder();
		if ($userFolder === null) {
			return [];
		}

		return $this->readableIn(userFolder: $userFolder, results: $results);
	}//end readableResults()

	/**
	 * The signed-in caller's file tree, or null when there is no caller or no tree.
	 *
	 * @return Folder|null The caller's file tree.
	 */
	private function callerFolder(): ?Folder {
		$user = $this->tree->userSession->getUser();
		if ($user === null) {
			return null;
		}

		try {
			return $this->tree->rootFolder->getUserFolder($user->getUID());
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FileReadScope] No file tree for the caller, nothing is readable',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end callerFolder()

	/**
	 * The hits whose file resolves for the caller, each file looked up once.
	 *
	 * @param Folder                           $userFolder The caller's file tree.
	 * @param array<int, array<string, mixed>> $results    Hits carrying `entity_type` and `entity_id`.
	 *
	 * @return array<int, array<string, mixed>> The readable hits, in their original order.
	 */
	private function readableIn(Folder $userFolder, array $results): array {
		$verdicts = [];
		$readable = [];
		foreach ($results as $result) {
			$fileId = $this->fileIdOf(result: $result);
			if ($fileId === null) {
				continue;
			}

			$verdicts[$fileId] ??= $this->mayRead(userFolder: $userFolder, fileId: $fileId);
			if ($verdicts[$fileId] === true) {
				$readable[] = $result;
			}
		}

		return $readable;
	}//end readableIn()

	/**
	 * Whether the caller may read one file.
	 *
	 * An object's file is answered by the object's read rule. Any other file
	 * by whether it resolves in the caller's own tree.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return bool True when the caller may read it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function mayReadFile(int $fileId): bool {
		$user = $this->tree->userSession->getUser();
		if ($user === null) {
			return false;
		}

		try {
			$userFolder = $this->tree->rootFolder->getUserFolder($user->getUID());
		} catch (Throwable $e) {
			return false;
		}

		return $this->mayRead(userFolder: $userFolder, fileId: $fileId);
	}//end mayReadFile()

	/**
	 * The Nextcloud file id a hit points at, or null when it is not a file hit.
	 *
	 * @param array<string, mixed> $result One hit.
	 *
	 * @return int|null The file id.
	 */
	private function fileIdOf(array $result): ?int {
		if (($result['entity_type'] ?? null) !== 'file') {
			return null;
		}

		return $this->numericId(entityId: ($result['entity_id'] ?? null));
	}//end fileIdOf()

	/**
	 * An entity id as a file id: an int, or a string of digits; null otherwise.
	 *
	 * @param mixed $entityId The hit's `entity_id`.
	 *
	 * @return int|null The file id.
	 */
	private function numericId(mixed $entityId): ?int {
		if (is_int($entityId) === true) {
			return $entityId;
		}

		if (is_string($entityId) === true && ctype_digit($entityId) === true) {
			return (int)$entityId;
		}

		return null;
	}//end numericId()

	/**
	 * Whether the file resolves in the caller's own file tree.
	 *
	 * @param Folder $userFolder The caller's file tree.
	 * @param int    $fileId     The file id.
	 *
	 * @return bool True when the caller can open it.
	 */
	private function mayRead(Folder $userFolder, int $fileId): bool {
		if ($this->rules->restrictions !== null && $this->rules->restrictions->mayRead(fileId: $fileId) === false) {
			return false;
		}

		try {
			return $this->resolves(userFolder: $userFolder, fileId: $fileId);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[FileReadScope] File lookup failed, treating the file as unreadable',
				context: ['file' => __FILE__, 'line' => __LINE__, 'fileId' => $fileId, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end mayRead()

	/**
	 * Whether the file is readable by the object's read rule, or else resolves in the caller's own file tree.
	 *
	 * An object's file is answered by the object's read rule: it sits in the openregister account's home,
	 * never in the caller's tree.
	 *
	 * @param Folder $userFolder The caller's file tree.
	 * @param int    $fileId     The file id.
	 *
	 * @return bool True when the caller can open it.
	 */
	private function resolves(Folder $userFolder, int $fileId): bool {
		$managed = $this->managedFileVerdict(fileId: $fileId);
		if ($managed !== null) {
			return $managed;
		}

		return $userFolder->getFirstNodeById($fileId) !== null;
	}//end resolves()

	/**
	 * The object rule's verdict on an object's file, or null for any other file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return bool|null True or false for an object's file, null when the file is not one.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function managedFileVerdict(int $fileId): ?bool {
		if ($this->rules->objectFileAccess === null) {
			return null;
		}

		$file = $this->managedFile(fileId: $fileId);
		if ($file === null) {
			return null;
		}

		// A managed file was found through the reader, so it is set here.
		$object = $this->fileService?->findObjectForFile(file: $file);
		if ($object === null) {
			return false;
		}

		return $this->rules->objectFileAccess->mayRead(object: $object);
	}//end managedFileVerdict()

	/**
	 * The file with this id when it lives in the object store, else null.
	 *
	 * Without the object-store reader no file is an object's file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File|null The object's file.
	 */
	private function managedFile(int $fileId): ?File {
		$reader = $this->fileService;
		if ($reader === null) {
			return null;
		}

		$file = $reader->getFileById(fileId: $fileId);
		if ($file === null || $reader->isManagedFile(node: $file) === false) {
			return null;
		}

		return $file;
	}//end managedFile()
}//end class
