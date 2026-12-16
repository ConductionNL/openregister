<?php

/**
 * SearchTrailSessionMetricsInterface: Unique-term, unique-user and per-session averages over a period.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use DateTime;

/**
 * Unique-term, unique-user and per-session averages over a period.
 *
 * One role of SearchTrailMapperInterface, which extends every role.
 */
interface SearchTrailSessionMetricsInterface {

	/**
	 * Get count of unique search terms for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return int Number of unique search terms
	 *
	 * @psalm-return int<0, max>
	 */
	public function getUniqueSearchTermsCount(?DateTime $from = null, ?DateTime $to = null): int;

	/**
	 * Get count of unique users for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return int Number of unique users
	 *
	 * @psalm-return int<0, max>
	 */
	public function getUniqueUsersCount(?DateTime $from = null, ?DateTime $to = null): int;

	/**
	 * Get average searches per session for the given time period
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return float Average searches per session
	 */
	public function getAverageSearchesPerSession(?DateTime $from = null, ?DateTime $to = null): float;

	/**
	 * Get average object views per session for the given time period
	 *
	 * This method queries the audit trail table to count 'read' actions per session
	 *
	 * @param DateTime|null $from Start date filter
	 * @param DateTime|null $to End date filter
	 *
	 * @return float Average object views per session
	 */
	public function getAverageObjectViewsPerSession(?DateTime $from = null, ?DateTime $to = null): float;
}//end interface
