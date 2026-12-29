<?php

/**
 * The open published-file digest records and the file and object each one names
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

/**
 * Reads the open digest records page by page, and finds the file and the object each one names.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */
final class PublishedDigestRecords {
	/**
	 * Constructor.
	 *
	 * @param FileDigestMapper           $digests The digest records.
	 * @param IRootFolder                $root    Finds a file by id.
	 * @param MagicObjectFinderInterface $objects Finds the object a file belongs to, as the system.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function __construct(
		private readonly FileDigestMapper $digests,
		private readonly IRootFolder $root,
		private readonly MagicObjectFinderInterface $objects,
	) {
	}//end __construct()

	/**
	 * The next page of open records.
	 *
	 * @param int $afterId The id of the last record already read; 0 for the first page.
	 * @param int $limit   Records per page.
	 *
	 * @return FileDigest[] The records.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function openAfter(int $afterId, int $limit): array {
		return $this->digests->findOpenAfter(afterId: $afterId, limit: $limit);
	}//end openAfter()

	/**
	 * The file a record names.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return Node|null The node with the record's file id, or null when there is none.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function fileOf(FileDigest $record): ?Node {
		return $this->root->getFirstNodeById((int)$record->getFileId());
	}//end fileOf()

	/**
	 * The object a record's file belongs to, found as the system and including deleted objects.
	 *
	 * @param FileDigest $record The record.
	 *
	 * @return mixed The object, or whatever the finder returns when there is none.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function ownerOf(FileDigest $record): mixed {
		$find = new MagicIdentifierFind(identifier: (string)$record->getObjectUuid(), includeDeleted: true);

		return $this->objects->findAcross(find: $find, _rbac: false, _multitenancy: false)['object'];
	}//end ownerOf()
}//end class
