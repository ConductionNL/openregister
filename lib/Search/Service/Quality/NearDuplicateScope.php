<?php

/**
 * OpenRegister NearDuplicateScope
 *
 * Turns the scope of a near-duplicate request (objects, a folder or files)
 * into the files the caller may read, before any text is compared.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;

/**
 * The readable files of one near-duplicate scope.
 */
final class NearDuplicateScope {

	/**
	 * The most files one request may compare.
	 */
	public const MAX_FILES = 5000;

	/**
	 * Constructor.
	 *
	 * @param FileScopeInterface $files An object's files, a folder's files, and whether the caller may read one.
	 */
	public function __construct(
		private readonly FileScopeInterface $files,
	) {
	}//end __construct()

	/**
	 * The files of the scope the caller may read, in ascending id order.
	 *
	 * Exactly one of the three scopes must be given. A folder scope takes the
	 * files directly in the folder. Every file is checked for read access
	 * before it is returned, so an unreadable file never reaches a comparison.
	 *
	 * @param array{objectIds: list<string>, folderId: int|null, fileIds: list<int>} $scope The objects whose attached
	 *                                                                                    files are compared, the folder
	 *                                                                                    whose files are compared, or
	 *                                                                                    the files compared.
	 *
	 * @return list<int> The readable file ids.
	 *
	 * @throws InvalidArgumentException When not exactly one scope is given, or it holds more than MAX_FILES files.
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
	 */
	public function readableFileIds(array $scope): array {
		$given = (int) ($scope['objectIds'] !== []) + (int) ($scope['folderId'] !== null) + (int) ($scope['fileIds'] !== []);
		if ($given !== 1) {
			throw new InvalidArgumentException('Give exactly one scope: objectIds, folderId or fileIds');
		}

		$candidates = $this->scopeFileIds(scope: $scope);
		if (count($candidates) > self::MAX_FILES) {
			throw new InvalidArgumentException('A near-duplicate scope may hold at most '.self::MAX_FILES.' files');
		}

		return $this->readableOf(candidates: $candidates);
	}//end readableFileIds()

	/**
	 * The files of these the caller may read, in their order.
	 *
	 * @param list<int> $candidates The file ids.
	 *
	 * @return list<int> The readable ones.
	 */
	private function readableOf(array $candidates): array {
		$readable = [];
		foreach ($candidates as $fileId) {
			if ($this->files->mayReadFile(fileId: $fileId) === true) {
				$readable[] = $fileId;
			}
		}

		return $readable;
	}//end readableOf()

	/**
	 * The distinct file ids the scope names, before any read check.
	 *
	 * @param array{objectIds: list<string>, folderId: int|null, fileIds: list<int>} $scope The objects, the folder or the files.
	 *
	 * @return list<int> The file ids, ascending.
	 */
	private function scopeFileIds(array $scope): array {
		$ids = $scope['fileIds'];
		if ($scope['objectIds'] !== []) {
			$ids = [];
			foreach ($this->files->fileIdsOfObjects(uuids: $scope['objectIds']) as $objectFileIds) {
				array_push($ids, ...$objectFileIds);
			}
		}

		if ($scope['folderId'] !== null) {
			$ids = $this->files->fileIdsInFolder(folderId: $scope['folderId']);
		}

		$ids = array_values(array_unique(array_map('intval', $ids)));
		sort($ids);

		return $ids;
	}//end scopeFileIds()
}//end class
