<?php

/**
 * Characterisation tests for ListingSyncParams: the uuid fallback order and the If-Modified-Since formats.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ListingSyncParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ListingSyncParams::class)]
class ListingSyncParamsFallbacksTest extends TestCase {

	/**
	 * Rows and the uuid each gives, in the order `@self.id`, `@self.uuid`, `id`, `uuid`.
	 *
	 * @return array<string, array{0: mixed, 1: string|null}>
	 */
	public static function rows(): array {
		return [
			'self id first' => [['@self' => ['id' => 'a', 'uuid' => 'b'], 'id' => 'c', 'uuid' => 'd'], 'a'],
			'self uuid next' => [['@self' => ['uuid' => 'b'], 'id' => 'c', 'uuid' => 'd'], 'b'],
			'own id next' => [['@self' => [], 'id' => 'c', 'uuid' => 'd'], 'c'],
			'own uuid last' => [['uuid' => 'd'], 'd'],
			'a scalar id' => [['id' => 42], '42'],
			'a self that is no list' => [['@self' => 'x', 'id' => 'c'], 'c'],
			'nothing set' => [['@self' => ['id' => null]], null],
			'an object without serialiser' => [new \stdClass(), null],
		];
	}//end rows()

	/**
	 * Each row gives the uuid of the first field set.
	 *
	 * @param mixed       $row      The row.
	 * @param string|null $expected The uuid.
	 *
	 * @return void
	 */
	#[DataProvider('rows')]
	public function testTheUuidFallsBackInOrder(mixed $row, ?string $expected): void {
		$this->assertSame($expected, ListingSyncParams::uuidOf($row));
	}//end testTheUuidFallsBackInOrder()

	/**
	 * If-Modified-Since headers and the bound each gives.
	 *
	 * @return array<string, array{0: string|null, 1: string|null}>
	 */
	public static function headers(): array {
		return [
			'RFC 7231' => ['Tue, 01 Dec 2026 10:00:00 GMT', '2026-12-01T10:00:00+00:00'],
			'RFC 850' => ['Tuesday, 01-Dec-26 10:00:00 GMT', '2026-12-01T10:00:00+00:00'],
			'asctime' => ['Tue Dec 1 10:00:00 2026', '2026-12-01T10:00:00+00:00'],
			'ATOM with offset' => ['2026-12-01T12:00:00+02:00', '2026-12-01T10:00:00+00:00'],
			'zulu' => ['2026-12-01T10:00:00Z', '2026-12-01T10:00:00+00:00'],
			'unreadable' => ['yesterday-ish', null],
			'blank' => ['   ', null],
			'none' => [null, null],
		];
	}//end headers()

	/**
	 * A readable header becomes an `updated` bound in UTC; anything else adds none.
	 *
	 * @param string|null $header   The header.
	 * @param string|null $expected The bound.
	 *
	 * @return void
	 */
	#[DataProvider('headers')]
	public function testTheHeaderFormatsGiveAUtcBound(?string $header, ?string $expected): void {
		$params = ListingSyncParams::rewrite(['_format' => 'jsonl'], $header);

		$this->assertArrayNotHasKey('_format', $params);
		$this->assertSame($expected, ($params['@self']['updated']['gt'] ?? null));
	}//end testTheHeaderFormatsGiveAUtcBound()
}//end class
