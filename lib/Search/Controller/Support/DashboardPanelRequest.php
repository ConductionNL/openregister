<?php

/**
 * OpenRegister dashboard panel request
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\ActivityWindow;

/**
 * What one combined dashboard panels read covers: the register/schema scope with
 * the look-back hours and most-active limit, and the date range of the audit action chart.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
final readonly class DashboardPanelRequest {
	/**
	 * Constructor.
	 *
	 * @param ActivityWindow $window The scope, the most-active limit and the look-back hours.
	 * @param string|null    $from   Start date of the audit action chart (Y-m-d).
	 * @param string|null    $till   End date of the audit action chart (Y-m-d).
	 */
	public function __construct(
		public ActivityWindow $window,
		public ?string $from=null,
		public ?string $till=null,
	) {
	}//end __construct()
}//end class
