<?php

/**
 * OpenRegister connection health report parts.
 *
 * The rows of a connection report's three parts (what needs attention, runs per source
 * system, all connections) and the notes for every read cap that was hit.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

/**
 * The rows a connection report renders as mail lines and as CSV.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
final class ConnectionHealthParts {
	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, string>>   $attention The rows that need attention.
	 * @param array<string, array<string, mixed>> $sources   The per-synchronization rows.
	 * @param array<int, array<string, string>>   $all       Every connection.
	 * @param array<int, string>                  $notes     The notes for the read caps that were hit.
	 */
	public function __construct(
		public readonly array $attention,
		public readonly array $sources,
		public readonly array $all,
		public readonly array $notes,
	) {
	}//end __construct()

	/**
	 * The number of data rows over the three parts.
	 *
	 * @return int
	 */
	public function rowCount(): int {
		return (count($this->attention) + count($this->sources) + count($this->all));
	}//end rowCount()
}//end class
