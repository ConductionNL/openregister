<?php

/**
 * ListingSyncParams: cursor paging, If-Modified-Since and JSON Lines on the object list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ListingSyncParams;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListingSyncParamsTest extends TestCase {
	public function testWithoutSyncOptionsTheParametersPassUnchanged(): void {
		$params = ['status' => 'nieuw', '_limit' => '20', '_order' => ['naam' => 'asc']];

		$this->assertSame($params, ListingSyncParams::rewrite(params: $params, ifModifiedSince: null));
		$this->assertFalse(ListingSyncParams::pagesByCursor(params: $params));
		$this->assertFalse(ListingSyncParams::wantsJsonLines(params: $params));
	}

	public function testTheFirstCursorPageOrdersByUuid(): void {
		$params = ListingSyncParams::rewrite(params: ['_cursor' => '', '_limit' => '1000'], ifModifiedSince: null);

		$this->assertSame(['_limit' => '1000', '_order' => ['@self.uuid' => 'ASC']], $params);
	}

	public function testANextCursorPageStartsAfterTheCursor(): void {
		$params = ListingSyncParams::rewrite(
			params: ['_cursor' => '7c1afc8a-f5b2-4c8e-83ac-d83d6fe597ad', 'status' => 'nieuw'],
			ifModifiedSince: null
		);

		$this->assertSame(
			[
				'status' => 'nieuw',
				'_order' => ['@self.uuid' => 'ASC'],
				'@self' => ['uuid' => ['gt' => '7c1afc8a-f5b2-4c8e-83ac-d83d6fe597ad']],
			],
			$params
		);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedCursors(): array {
		return [
			'malformed' => [['_cursor' => "x' or 1=1"], '_cursor must be empty'],
			'a line ending' => [['_cursor' => "7c1afc8a-f5b2-4c8e-83ac-d83d6fe597ad\n"], '_cursor must be empty'],
			'array' => [['_cursor' => ['a']], '_cursor must be empty'],
			'with order' => [['_cursor' => '', '_order' => ['naam' => 'asc']], 'cannot be combined with _order'],
			'with page' => [['_cursor' => '', '_page' => '2'], 'cannot be combined with _page'],
			'with offset' => [['_cursor' => 'abc', '_offset' => '20'], 'cannot be combined with _offset'],
		];
	}

	/**
	 * @param array<string, mixed> $params  The request parameters.
	 * @param string               $message A part of the refusal.
	 */
	#[DataProvider('refusedCursors')]
	public function testACursorThatCannotPageStablyIsRefused(array $params, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		ListingSyncParams::rewrite(params: $params, ifModifiedSince: null);
	}

	public function testIfModifiedSinceNarrowsToObjectsUpdatedAfterIt(): void {
		$params = ListingSyncParams::rewrite(params: ['_includeDeleted' => 'true'], ifModifiedSince: 'Wed, 18 Mar 2026 00:00:00 GMT');

		$this->assertSame(['_includeDeleted' => 'true', '@self' => ['updated' => ['gt' => '2026-03-18T00:00:00+00:00']]], $params);
	}

	public function testIfModifiedSinceKeepsTheCallersOwnBoundsAndAnExactValue(): void {
		$bounded = ListingSyncParams::rewrite(
			params: ['@self' => ['updated' => ['lt' => '2026-04-01'], 'owner' => 'jan']],
			ifModifiedSince: 'Wed, 18 Mar 2026 00:00:00 GMT'
		);
		$exact = ListingSyncParams::rewrite(params: ['@self' => ['updated' => '2026-03-19']], ifModifiedSince: 'Wed, 18 Mar 2026 00:00:00 GMT');

		$this->assertSame(['updated' => ['lt' => '2026-04-01', 'gt' => '2026-03-18T00:00:00+00:00'], 'owner' => 'jan'], $bounded['@self']);
		$this->assertSame(['updated' => '2026-03-19'], $exact['@self']);
	}

	public function testAnUnreadableIfModifiedSinceIsIgnored(): void {
		$this->assertSame([], ListingSyncParams::rewrite(params: [], ifModifiedSince: 'yesterday-ish'));
		$this->assertSame([], ListingSyncParams::rewrite(params: [], ifModifiedSince: ''));
	}

	public function testJsonLinesIsAskedByFormatAndTheFormatIsNotAFilter(): void {
		$this->assertTrue(ListingSyncParams::wantsJsonLines(params: ['_format' => 'JSONL']));
		$this->assertFalse(ListingSyncParams::wantsJsonLines(params: ['_format' => 'csv']));
		$this->assertSame(['_limit' => '5'], ListingSyncParams::rewrite(params: ['_format' => 'jsonl', '_limit' => '5'], ifModifiedSince: null));
	}

	public function testTheNextCursorIsTheLastRowOfAFullPage(): void {
		$rows = [['@self' => ['id' => 'a']], ['@self' => ['id' => 'b']]];

		$this->assertSame('b', ListingSyncParams::nextCursor(results: $rows, limit: 2));
		$this->assertNull(ListingSyncParams::nextCursor(results: $rows, limit: 3));
		$this->assertNull(ListingSyncParams::nextCursor(results: [], limit: 0));
		$this->assertSame('c', ListingSyncParams::uuidOf(row: ['id' => 'c']));
		$this->assertNull(ListingSyncParams::uuidOf(row: 'no row'));
	}
}//end class
