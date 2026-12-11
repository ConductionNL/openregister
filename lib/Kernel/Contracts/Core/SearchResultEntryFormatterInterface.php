<?php

/**
 * Core port: turn one rendered object row into a Nextcloud unified-search result entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Search\SearchResultEntry;

/**
 * What a search provider outside Core asks of the shared result formatter.
 *
 * Implemented by Core's shared search-result formatter, whose own interface
 * (Service/Search/ObjectSearchResultFormatterInterface) extends this port, so its existing readers format unchanged.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
interface SearchResultEntryFormatterInterface {

	/**
	 * Build a `SearchResultEntry` for one rendered search result row.
	 *
	 * @param array|ObjectEntity $result The rendered object data (already RBAC-filtered),
	 *                                   or the entity itself (normalised internally)
	 * @param string|null        $term   The search term (null/empty for filter-only browse)
	 *
	 * @return SearchResultEntry The formatted result entry
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function format(array|ObjectEntity $result, ?string $term): SearchResultEntry;

	/**
	 * Where a file attached to this object opens: its owning app's file route, or null for the object's own link.
	 *
	 * @param array|ObjectEntity $owner  The object the file is attached to.
	 * @param int                $fileId The file id.
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function fileUrl(array|ObjectEntity $owner, int $fileId): ?string;
}//end interface
