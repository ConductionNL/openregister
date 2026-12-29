<?php

/**
 * A TimeManager row still to be written: its table and its own columns.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * A TimeManager row still to be written: the table and the row's own columns.
 *
 * The owner, uuid, timestamps, commit and status are added by {@see TimeManagerRows::insert()}.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerNewRow {

	/**
	 * Constructor.
	 *
	 * @param string                     $table  The TimeManager table.
	 * @param array<string, string|bool> $values The row's own columns (name, project_uuid, start, billable, ...).
	 */
	public function __construct(
		public readonly string $table,
		public readonly array $values,
	) {
	}//end __construct()
}//end class
