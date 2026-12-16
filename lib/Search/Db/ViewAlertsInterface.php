<?php

/**
 * ViewAlertsInterface: one role of ViewMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Db;

/**
 * The views that carry an alert, for the alert sweep.
 */
interface ViewAlertsInterface {

	/**
	 * Views carrying an alert, oldest evaluation first.
	 *
	 * 🔑 THE ORDER IS THE WATERMARK. Taking the least recently evaluated views
	 * means a bounded pass walks the whole set over several ticks instead of
	 * re-counting the same busy ones, so no view starves behind a neighbour.
	 * A view never evaluated sorts first, which is what makes an alert somebody
	 * set a minute ago run on the next pass.
	 *
	 * @param int $limit Most views to return.
	 *
	 * @return View[] The views.
	 *
	 * @psalm-return array<int, View>
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-alert-sweep-is-bounded
	 */
	public function findWithAlerts(int $limit): array;
}//end interface
