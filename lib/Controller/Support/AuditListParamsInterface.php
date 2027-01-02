<?php

/**
 * OpenRegister audit list parameters contract
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * What the audit trail desks read from a list request: its paging, its filters and its scope.
 *
 * The desks are typed against this contract, so they do not all name the class that reads the request.
 */
interface AuditListParamsInterface {

	/**
	 * The request's pagination, sort and filters as one map.
	 *
	 * @return array<string, mixed>
	 */
	public function extractRequestParameters(): array;

	/**
	 * The filters with the list scope and the period applied.
	 *
	 * @param array<string, mixed> $filters The filters read from the request
	 *
	 * @return array<string, mixed> The filters with the scope and the period
	 *
	 * @throws \InvalidArgumentException When a bound is not a date.
	 */
	public function listScope(array $filters): array;

	/**
	 * Whether the caller asked for the keyset-paged list.
	 *
	 * @return bool True when `cursor` (or `_cursor`) is present, even empty for the first page.
	 */
	public function wantsCursor(): bool;

	/**
	 * The audit page's filters, read from the request.
	 *
	 * @return array<string, mixed> The filters for AuditTrailPageQuery.
	 */
	public function pageFilters(): array;
}//end interface
