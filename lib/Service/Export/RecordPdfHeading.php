<?php

/**
 * OpenRegister RecordPdfHeading
 *
 * What heads one record's PDF table: its title and its id row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

/**
 * A record's name and id, as the heading and the first row of its PDF table.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */
final class RecordPdfHeading {

	/**
	 * The heading of one record.
	 *
	 * @param string|null $name The record's name, or null when it has none.
	 * @param string|null $uuid The record's id, or null when it has none.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function __construct(
		public readonly ?string $name,
		public readonly ?string $uuid,
	) {
	}//end __construct()

	/**
	 * The table's title: the record's name, else its id, else `Record`.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
	 */
	public function title(): string {
		return ($this->name ?? $this->uuid ?? 'Record');
	}//end title()
}//end class
