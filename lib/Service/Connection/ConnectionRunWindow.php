<?php

/**
 * OpenRegister connection run window.
 *
 * The synchronization runs of a connection report's lookback and of the window of the same
 * length before it, the time the lookback ends and the synchronization names.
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
 * The runs a connection report compares.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
final class ConnectionRunWindow {
	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>>                   $current  The runs that started in the lookback.
	 * @param array<int, array<string, mixed>>                   $previous The runs that started in the window before it.
	 * @param int                                                $now      Unix time at the end of the lookback.
	 * @param array<string, array{name: string, source: string}> $names    Synchronization and source names, by synchronization id.
	 */
	public function __construct(
		public readonly array $current,
		public readonly array $previous,
		public readonly int $now,
		public readonly array $names,
	) {
	}//end __construct()
}//end class
