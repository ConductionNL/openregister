<?php

/**
 * The lowest-quality listing for a register and schema, as the quality API reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Quality\QualityListingRequest;
use OCA\OpenRegister\Service\Quality\QualityListingWindow;

/**
 * The lowest-quality listing for a register and schema, as the quality API reads it.
 *
 * Declares only what callers outside lib/Service use; the container binds it
 * to {@see QualityStatisticsService} in ContractBindings.
 */
interface QualityStatisticsServiceInterface {

	/**
	 * Default page size for the lowest-quality listing.
	 *
	 * @var int
	 */
	public const DEFAULT_LIMIT = QualityListingWindow::DEFAULT_LIMIT;

	/**
	 * List objects of a register/schema ascending by quality score.
	 *
	 * @param QualityListingRequest $request The register and schema (id, uuid or slug), the optional status filter
	 *                                       (`good`/`fair`/`poor`) and the window: sort field and order, page size and offset.
	 *
	 * @return array{
	 *   items: array<int, array{id: string, qualityScore: float|null, qualityStatus: string|null}>,
	 *   total: int,
	 *   limit: int,
	 *   offset: int
	 * } Paginated listing, worst-first by default.
	 *
	 * @spec openspec/changes/mdm-surface-api/tasks.md#task-1
	 */
	public function lowestQuality(QualityListingRequest $request): array;
}//end interface
