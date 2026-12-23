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

use DateTime;
use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardPeriod;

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

	/**
	 * The window's scope over the chart's date range; an absent bound stays open.
	 *
	 * @return DashboardPeriod The period.
	 *
	 * @throws \Exception When a bound is not a date.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function period(): DashboardPeriod {
		return $this->window->scope->during(from: $this->dateOrNull(value: $this->from), till: $this->dateOrNull(value: $this->till));
	}//end period()

	/**
	 * A date from a Y-m-d bound, or null when there is none.
	 *
	 * @param string|null $value The Y-m-d bound.
	 *
	 * @return DateTime|null
	 *
	 * @throws \Exception When the value is not a date.
	 */
	private function dateOrNull(?string $value): ?DateTime {
		if ($value === null) {
			return null;
		}

		return new DateTime($value);
	}//end dateOrNull()
}//end class
