<?php

/**
 * NocoDbCellValue - one NocoDB records-API cell as a neutral value
 *
 * Split out of NocoDbBaseReader: link cells become row ids, multi-select cells
 * labels, attachments the neutral attachment shape and numeric cells numbers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Converts one NocoDB cell by its column type.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class NocoDbCellValue {
	/**
	 * The column types that link to another table's rows.
	 */
	private const LINKS = ['LinkToAnotherRecord', 'Links'];

	/**
	 * One cell as a neutral value.
	 *
	 * @param mixed  $raw  The cell as the records API gives it.
	 * @param string $type The column type.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function value(mixed $raw, string $type): mixed {
		if ($raw === null || $raw === '') {
			return null;
		}

		if (in_array($type, self::LINKS, true) === true) {
			return $this->linkIds(raw: $raw);
		}

		return $this->typed(raw: $raw, type: $type);
	}//end value()

	/**
	 * A filled, non-link cell by its column type.
	 *
	 * @param mixed  $raw  The cell.
	 * @param string $type The column type.
	 *
	 * @return mixed
	 */
	private function typed(mixed $raw, string $type): mixed {
		return match ($type) {
			'MultiSelect' => $this->options(raw: $raw),
			'Attachment' => BaseAttachments::fromCell(raw: $raw, keys: ['name' => 'title', 'size' => 'size', 'mime' => 'mimetype', 'url' => 'url']),
			'Checkbox' => (bool) $raw,
			'Number', 'Rating', 'Year' => $this->wholeNumber(raw: $raw),
			'Decimal', 'Currency', 'Percent', 'Duration' => $this->decimal(raw: $raw),
			default => $raw,
		};
	}//end typed()

	/**
	 * The linked row ids of a link cell: one record object or a list of them; a bare count is no link.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return list<string>
	 */
	private function linkIds(mixed $raw): array {
		if (is_array($raw) === false) {
			return [];
		}

		if (array_is_list($raw) === false) {
			$raw = [$raw];
		}

		$ids = array_map(fn (mixed $link): ?string => $this->linkId(link: $link), $raw);
		return array_values(array_filter($ids, static fn (?string $id): bool => $id !== null));
	}//end linkIds()

	/**
	 * The row id one link names: the linked record's `Id` (or `id`), or a bare id.
	 *
	 * @param mixed $link One linked record, or its id.
	 *
	 * @return string|null The row id, or null when the link names none.
	 */
	private function linkId(mixed $link): ?string {
		$id = $link;
		if (is_array($link) === true) {
			$id = ($link['Id'] ?? $link['id'] ?? null);
		}

		if (is_scalar($id) === false) {
			return null;
		}

		return (string) $id;
	}//end linkId()

	/**
	 * The labels of a multi-select cell, which NocoDB gives comma separated.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return list<string>
	 */
	private function options(mixed $raw): array {
		if (is_array($raw) === true) {
			return array_values(array_map('strval', $raw));
		}

		return array_values(array_filter(array_map('trim', explode(',', (string) $raw)), static fn (string $label): bool => $label !== ''));
	}//end options()

	/**
	 * A numeric cell as a whole number; anything else is kept as given.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return mixed
	 */
	private function wholeNumber(mixed $raw): mixed {
		if (is_numeric($raw) === false) {
			return $raw;
		}

		return (int) $raw;
	}//end wholeNumber()

	/**
	 * A numeric cell as a decimal number; anything else is kept as given.
	 *
	 * @param mixed $raw The cell.
	 *
	 * @return mixed
	 */
	private function decimal(mixed $raw): mixed {
		if (is_numeric($raw) === false) {
			return $raw;
		}

		return (float) $raw;
	}//end decimal()
}//end class
