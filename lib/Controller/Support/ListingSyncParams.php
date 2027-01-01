<?php

/**
 * ListingSyncParams — the object list's options for external sync and BI tools.
 *
 * Three options let an ETL tool or data pipeline read a schema without
 * offset paging:
 *
 * - `_cursor`: keyset paging on the object UUID. The first page sends it
 *   empty, every next page the `_nextCursor` of the previous one. The page is
 *   ordered by UUID and starts after the cursor, so a full sync neither skips
 *   nor repeats an object, however many are written meanwhile. It cannot be
 *   combined with `_order`, `_page` or `_offset`, which would break that.
 * - `If-Modified-Since`: only objects updated after that moment (a create
 *   sets `updated` too). An unreadable date is ignored, as RFC 9110 asks.
 *   With `_includeDeleted=true` soft-deleted objects come along, so a sync
 *   sees deletions.
 * - `_format=jsonl`: the list as JSON Lines (`application/x-ndjson`), one
 *   object per line, streamed page by page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Rewrites the sync options of an object list into ordinary search parameters.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */
final class ListingSyncParams {
	/**
	 * The cursor parameter.
	 */
	public const CURSOR = '_cursor';

	/**
	 * The format parameter.
	 */
	public const FORMAT = '_format';

	/**
	 * The JSON Lines format value.
	 */
	public const JSONL = 'jsonl';

	/**
	 * The JSON Lines media type.
	 */
	public const JSONL_MEDIA_TYPE = 'application/x-ndjson';

	/**
	 * Whether the request pages by cursor.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool True when `_cursor` is present, even empty for the first page.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	public static function pagesByCursor(array $params): bool {
		return array_key_exists(self::CURSOR, $params) === true;
	}//end pagesByCursor()

	/**
	 * Whether the request asks for JSON Lines.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	public static function wantsJsonLines(array $params): bool {
		return is_string(($params[self::FORMAT] ?? null)) === true && strtolower(trim($params[self::FORMAT])) === self::JSONL;
	}//end wantsJsonLines()

	/**
	 * The parameters with the sync options turned into filters and an order.
	 *
	 * @param array<string, mixed> $params          The request parameters.
	 * @param string|null          $ifModifiedSince The If-Modified-Since header, null or empty without one.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the cursor is malformed, or combined with an order or offset.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	public static function rewrite(array $params, ?string $ifModifiedSince): array {
		unset($params[self::FORMAT]);

		$since = self::modifiedSince(header: $ifModifiedSince);
		if ($since !== null) {
			$params = self::addSelfBound(params: $params, bound: ['column' => 'updated', 'operator' => 'gt', 'value' => $since]);
		}

		if (self::pagesByCursor(params: $params) === false) {
			return $params;
		}

		return self::pageByCursor(params: $params);
	}//end rewrite()

	/**
	 * Replace the cursor parameter with a UUID order and, past the first page, a UUID bound.
	 *
	 * @param array<string, mixed> $params The request parameters, holding the cursor.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the cursor is malformed, or combined with an order or offset.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function pageByCursor(array $params): array {
		$cursor = $params[self::CURSOR];
		unset($params[self::CURSOR]);
		self::assertCursorShape(cursor: $cursor);
		self::assertNoPagingConflict(params: $params);

		$params['_order'] = ['@self.uuid' => 'ASC'];
		if ($cursor !== '') {
			$params = self::addSelfBound(params: $params, bound: ['column' => 'uuid', 'operator' => 'gt', 'value' => $cursor]);
		}

		return $params;
	}//end pageByCursor()

	/**
	 * Refuse a cursor that is neither empty nor a UUID-shaped token.
	 *
	 * @param mixed $cursor The cursor parameter.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the cursor is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function assertCursorShape(mixed $cursor): void {
		if (is_string($cursor) === false || ($cursor !== '' && preg_match('/^[A-Za-z0-9-]{1,64}$/D', $cursor) !== 1)) {
			throw new InvalidArgumentException('_cursor must be empty for the first page or the _nextCursor of the previous page');
		}
	}//end assertCursorShape()

	/**
	 * Refuse an order or offset next to a cursor, which pages by UUID.
	 *
	 * @param array<string, mixed> $params The request parameters without the cursor.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an order or offset parameter is present.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function assertNoPagingConflict(array $params): void {
		foreach (['_order', '_page', '_offset', 'page', 'offset'] as $conflicting) {
			if (array_key_exists($conflicting, $params) === true) {
				throw new InvalidArgumentException('_cursor pages by UUID and cannot be combined with '.$conflicting);
			}
		}
	}//end assertNoPagingConflict()

	/**
	 * The cursor of the next page, or null when this page was the last.
	 *
	 * @param array<int, mixed> $results The rendered rows of this page.
	 * @param int               $limit   The page size asked for.
	 *
	 * @return string|null The last row's UUID when the page is full.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	public static function nextCursor(array $results, int $limit): ?string {
		if ($limit < 1 || count($results) < $limit) {
			return null;
		}

		return self::uuidOf(row: end($results));
	}//end nextCursor()

	/**
	 * The UUID of a rendered row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	public static function uuidOf(mixed $row): ?string {
		$row = self::rowArray(row: $row);
		if ($row === null) {
			return null;
		}

		return self::nonEmptyString(value: self::rawUuid(row: $row));
	}//end uuidOf()

	/**
	 * A rendered row as an array, serialising an object that can, or null for anything else.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<mixed>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function rowArray(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return null;
		}

		return $row;
	}//end rowArray()

	/**
	 * The row's UUID as stored: `@self.id`, `@self.uuid`, then the row's own `id` or `uuid`.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @return mixed The first one set, or null.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function rawUuid(array $row): mixed {
		$self = $row['@self'] ?? [];

		return $self['id'] ?? $self['uuid'] ?? self::ownUuid(row: $row);
	}//end rawUuid()

	/**
	 * The row's own `id` or `uuid`.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @return mixed The first one set, or null.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function ownUuid(array $row): mixed {
		return $row['id'] ?? $row['uuid'] ?? null;
	}//end ownUuid()

	/**
	 * A scalar as a non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_scalar($value) === false || (string)$value === '') {
			return null;
		}

		return (string)$value;
	}//end nonEmptyString()

	/**
	 * The If-Modified-Since moment in UTC ISO 8601, or null for none or an unreadable one.
	 *
	 * @param string|null $header The header.
	 *
	 * @return string|null
	 */
	private static function modifiedSince(?string $header): ?string {
		$header = trim((string)$header);
		if ($header === '') {
			return null;
		}

		return self::parseHttpDate(header: $header);
	}//end modifiedSince()

	/**
	 * A non-empty HTTP date header in UTC ISO 8601, trying the formats a client may send, or null.
	 *
	 * @param string $header The trimmed header.
	 *
	 * @return string|null
	 */
	private static function parseHttpDate(string $header): ?string {
		$utc = new DateTimeZone('UTC');
		foreach ([DateTimeInterface::RFC7231, DateTimeInterface::RFC850, 'D M j H:i:s Y', DateTimeInterface::ATOM, 'Y-m-d\TH:i:s\Z'] as $format) {
			$moment = DateTimeImmutable::createFromFormat($format, $header, $utc);
			if ($moment !== false) {
				return $moment->setTimezone($utc)->format(DateTimeInterface::ATOM);
			}
		}

		return null;
	}//end parseHttpDate()

	/**
	 * Add one bound on a metadata column, keeping what the caller already asked for.
	 *
	 * @param array<string, mixed>                                  $params The parameters.
	 * @param array{column: string, operator: string, value: string} $bound  The `@self` column, the operator and the value.
	 *
	 * @return array<string, mixed>
	 */
	private static function addSelfBound(array $params, array $bound): array {
		['column' => $column, 'operator' => $operator, 'value' => $value] = $bound;
		$self = $params['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		$current = $self[$column] ?? [];
		if (is_array($current) === false) {
			// An exact value already narrows more than a bound would.
			return $params;
		}

		$current[$operator] ??= $value;
		$self[$column] = $current;
		$params['@self'] = $self;

		return $params;
	}//end addSelfBound()
}//end class
