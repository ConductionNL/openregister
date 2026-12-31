<?php

/**
 * OpenRegister FileChunkScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/scoped-file-content-search/spec.md#requirement-an-app-can-search-the-content-of-the-files-one-user-may-read-req-sfcs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

/**
 * Where a file-chunk search looks and how many rows it returns: the file ids
 * (positive integers only) and the most rows.
 *
 * @spec openspec/specs/scoped-file-content-search/spec.md#requirement-an-app-can-search-the-content-of-the-files-one-user-may-read-req-sfcs-001
 */
final class FileChunkScope {
	/**
	 * Constructor.
	 *
	 * @param list<int> $ids   The file ids, positive integers only.
	 * @param int       $limit The most rows.
	 *
	 * @spec openspec/specs/scoped-file-content-search/spec.md#requirement-an-app-can-search-the-content-of-the-files-one-user-may-read-req-sfcs-001
	 */
	public function __construct(
		public readonly array $ids,
		public readonly int $limit,
	) {
	}//end __construct()

	/**
	 * The ids as a comma-separated list, safe to place in a statement because they are integers.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/scoped-file-content-search/spec.md#requirement-an-app-can-search-the-content-of-the-files-one-user-may-read-req-sfcs-001
	 */
	public function idList(): string {
		return implode(',', $this->ids);
	}//end idList()
}//end class
