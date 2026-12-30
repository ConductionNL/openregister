<?php

/**
 * VersionClaim reads the version a write expects: `_expectedUpdated` from the
 * body first, else an If-Match header that holds a timestamp, normalised to ATOM.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-every-write-path-asserts-the-expected-version-req-cso-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\VersionClaim;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the expected-version claim of a write.
 */
#[CoversClass(VersionClaim::class)]
class VersionClaimTest extends TestCase {

	/**
	 * A claim over a request with the given body value and If-Match header.
	 *
	 * @param string|null $expected The `_expectedUpdated` body value.
	 * @param string      $ifMatch  The If-Match header ('' when absent).
	 *
	 * @return VersionClaim
	 */
	private function claim(?string $expected, string $ifMatch): VersionClaim {
		$request = $this->createStub(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key): ?string => match ($key) { '_expectedUpdated' => $expected, default => null }
		);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => match ($name) { 'If-Match' => $ifMatch, default => '' }
		);

		return new VersionClaim(request: $request);
	}//end claim()

	/**
	 * The body's `_expectedUpdated` wins over the header, as given.
	 *
	 * @return void
	 */
	public function testTheBodyValueWinsAsGiven(): void {
		self::assertSame(
			expected: '2026-12-01 10:00:00',
			actual: $this->claim(expected: '2026-12-01 10:00:00', ifMatch: '"2025-01-01T00:00:00+00:00"')->version()
		);
	}//end testTheBodyValueWinsAsGiven()

	/**
	 * If-Match headers and the version they claim.
	 *
	 * @return array<string, array{string, string|null}>
	 */
	public static function headers(): array {
		return [
			'quoted ATOM' => ['"2026-12-01T10:00:00+00:00"', '2026-12-01T10:00:00+00:00'],
			'unquoted with spaces' => ['  2026-12-01T10:00:00+01:00 ', '2026-12-01T10:00:00+01:00'],
			'date only' => ['"2026-12-01"', '2026-12-01T00:00:00+00:00'],
			'an etag hash' => ['"a1b2c3d4"', null],
			'a wildcard' => ['*', null],
			'absent' => ['', null],
			'date-shaped but invalid' => ['"2026-12-01 nonsense"', null],
		];
	}//end headers()

	/**
	 * Without a body value, an If-Match timestamp is normalised to ATOM; anything else claims no version.
	 *
	 * @param string      $ifMatch  The If-Match header.
	 * @param string|null $expected The claimed version.
	 *
	 * @return void
	 */
	#[DataProvider('headers')]
	public function testTheIfMatchHeaderIsReadAsATimestamp(string $ifMatch, ?string $expected): void {
		$previous = date_default_timezone_get();
		date_default_timezone_set('UTC');
		try {
			self::assertSame(expected: $expected, actual: $this->claim(expected: null, ifMatch: $ifMatch)->version());
		} finally {
			date_default_timezone_set($previous);
		}
	}//end testTheIfMatchHeaderIsReadAsATimestamp()

	/**
	 * A blank body value does not count: the header is read instead.
	 *
	 * @return void
	 */
	public function testABlankBodyValueFallsBackToTheHeader(): void {
		self::assertSame(
			expected: '2026-12-01T10:00:00+00:00',
			actual: $this->claim(expected: '   ', ifMatch: '"2026-12-01T10:00:00+00:00"')->version()
		);
	}//end testABlankBodyValueFallsBackToTheHeader()
}//end class
