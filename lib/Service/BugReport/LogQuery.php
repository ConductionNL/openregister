<?php

/**
 * OpenRegister support log query
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

/**
 * A validated log query: which request ids, how far back, how many lines.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
final class LogQuery {

	/**
	 * Constructor.
	 *
	 * @param list<string> $requestIds Request ids to keep; empty keeps every request
	 * @param int|null     $minutes    Only lines from the last N minutes; null applies no time window
	 * @param int          $limit      The most lines to return
	 *
	 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
	 */
	public function __construct(
		public readonly array $requestIds,
		public readonly ?int $minutes,
		public readonly int $limit,
	) {
	}//end __construct()
}//end class
