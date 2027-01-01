<?php

/**
 * NocoDbCellValue: one NocoDB record cell turned into a neutral value.
 *
 * NocoDB gives link cells as one record object or a list of them, multi-select
 * cells as comma-separated labels and numbers as strings. This class turns
 * each into the plain value the neutral base set carries, so the reader keeps
 * only the walk over tables, columns and rows.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Turns one NocoDB cell into a neutral value.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class NocoDbCellValue
{

    /**
     * NocoDB link column types.
     *
     * @var list<string>
     */
    public const LINKS = ['LinkToAnotherRecord', 'Links'];

    /**
     * NocoDB column types that hold whole numbers.
     *
     * @var list<string>
     */
    private const WHOLE_NUMBERS = ['Number', 'Rating', 'Year'];

    /**
     * NocoDB column types that hold decimal numbers.
     *
     * @var list<string>
     */
    private const DECIMALS = ['Decimal', 'Currency', 'Percent', 'Duration'];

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
    public function of(mixed $raw, string $type): mixed
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return $this->typed(raw: $raw, type: $type);
    }//end of()

    /**
     * One non-empty cell as a neutral value, by its column type.
     *
     * @param mixed  $raw  The cell, neither null nor an empty string.
     * @param string $type The column type.
     *
     * @return mixed
     */
    private function typed(mixed $raw, string $type): mixed
    {
        if (in_array($type, self::LINKS, true) === true) {
            return $this->linkIds(raw: $raw);
        }

        return match (true) {
            in_array($type, self::WHOLE_NUMBERS, true) => $this->wholeNumber(raw: $raw),
            in_array($type, self::DECIMALS, true) => $this->decimal(raw: $raw),
            default => $this->byName(raw: $raw, type: $type),
        };
    }//end typed()

    /**
     * One non-empty cell of a column type known by its name.
     *
     * @param mixed  $raw  The cell, neither null nor an empty string.
     * @param string $type The column type.
     *
     * @return mixed
     */
    private function byName(mixed $raw, string $type): mixed
    {
        return match ($type) {
            'MultiSelect' => $this->options(raw: $raw),
            'Attachment' => BaseAttachments::fromCell(raw: $raw, keys: ['name' => 'title', 'size' => 'size', 'mime' => 'mimetype', 'url' => 'url']),
            'Checkbox' => (bool) $raw,
            default => $raw,
        };
    }//end byName()

    /**
     * The linked row ids of a link cell: one record object or a list of them; a bare count is no link.
     *
     * @param mixed $raw The cell.
     *
     * @return list<string>
     */
    private function linkIds(mixed $raw): array
    {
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
    private function linkId(mixed $link): ?string
    {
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
    private function options(mixed $raw): array
    {
        if (is_array($raw) === true) {
            return array_values(array_map('strval', $raw));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string) $raw)), static fn (string $label): bool => $label !== ''));
    }//end options()

    /**
     * A whole-number cell as an integer; anything not numeric is kept as given.
     *
     * @param mixed $raw The cell.
     *
     * @return mixed
     */
    private function wholeNumber(mixed $raw): mixed
    {
        if (is_numeric($raw) === false) {
            return $raw;
        }

        return (int) $raw;
    }//end wholeNumber()

    /**
     * A decimal cell as a float; anything not numeric is kept as given.
     *
     * @param mixed $raw The cell.
     *
     * @return mixed
     */
    private function decimal(mixed $raw): mixed
    {
        if (is_numeric($raw) === false) {
            return $raw;
        }

        return (float) $raw;
    }//end decimal()
}//end class
