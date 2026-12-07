<?php

/**
 * CountsThroughFindAll: an object-source count that is the number of objects findAll() returns.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;


/**
 * count() for a provider whose sources cannot count without reading.
 */
trait CountsThroughFindAll {

	/**
	 * {@inheritDoc}
	 *
	 * @param SourcedTable $source The register, the sourced schema and its object-source `config` block.
	 * @param array<string, mixed> $query    Query (filters/limit/offset), as for findAll().
	 *
	 * @return int The number of matching virtual objects.
	 *
	 * The count is of every match, not of the page asked for: the query's limit and offset are dropped, so a
	 * request for one row (a figure's or a summary's count) does not count one. The provider's own read cap
	 * still applies.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#task-5.1
	 */
	public function count(SourcedTable $source, array $query = []): int {
		unset($query['limit'], $query['offset']);

		return count($this->findAll(source: $source, query: $query));
	}//end count()
}//end trait
