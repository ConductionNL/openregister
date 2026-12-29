<?php

/**
 * Unit tests for BulkJobParams.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkJobParams;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bulk job routes read their parameters by name, bounded where a page is asked for.
 */
#[CoversClass(BulkJobParams::class)]
final class BulkJobParamsTest extends TestCase {

	/**
	 * Parameters over a request that answers from a fixed map.
	 *
	 * @param array<string, mixed> $values The request parameters.
	 *
	 * @return BulkJobParams The reader.
	 */
	private function params(array $values): BulkJobParams {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($values[$name] ?? $default)
		);

		return new BulkJobParams(request: $request);
	}//end params()

	/**
	 * An array parameter is returned as sent; anything else, or nothing, is an empty array.
	 *
	 * @return void
	 */
	public function testAnArrayParameterIsReturnedOnlyWhenItIsAnArray(): void {
		$params = $this->params(values: ['selection' => ['ids' => ['a', 'b']], 'parameters' => 'not-an-array']);

		self::assertSame(['ids' => ['a', 'b']], $params->array(name: 'selection'));
		self::assertSame([], $params->array(name: 'parameters'));
		self::assertSame([], $params->array(name: 'missing'));
	}//end testAnArrayParameterIsReturnedOnlyWhenItIsAnArray()

	/**
	 * A page size is bounded to between 1 and the largest page, and falls back when absent or not a number.
	 *
	 * @return void
	 */
	public function testAPageSizeIsBoundedAndFallsBack(): void {
		self::assertSame(20, $this->params(values: ['limit' => '20'])->pageSize(name: 'limit', fallback: 50));
		self::assertSame(BulkJobParams::MAX_PAGE, $this->params(values: ['limit' => '100000'])->pageSize(name: 'limit', fallback: 50));
		self::assertSame(1, $this->params(values: ['limit' => '-3'])->pageSize(name: 'limit', fallback: 50));
		self::assertSame(50, $this->params(values: ['limit' => 'many'])->pageSize(name: 'limit', fallback: 50));
		self::assertSame(100, $this->params(values: [])->pageSize(name: 'limit', fallback: 100));
	}//end testAPageSizeIsBoundedAndFallsBack()

	/**
	 * An offset is never negative and is not capped at one page, so members beyond the first page stay reachable.
	 *
	 * @return void
	 */
	public function testAnOffsetIsNotCappedAtOnePage(): void {
		self::assertSame(1200, $this->params(values: ['offset' => '1200'])->offset(name: 'offset'));
		self::assertSame(0, $this->params(values: ['offset' => '-5'])->offset(name: 'offset'));
		self::assertSame(0, $this->params(values: ['offset' => 'x'])->offset(name: 'offset'));
		self::assertSame(0, $this->params(values: [])->offset(name: 'offset'));
	}//end testAnOffsetIsNotCappedAtOnePage()

	/**
	 * An optional string is null when not sent and a string otherwise.
	 *
	 * @return void
	 */
	public function testAnOptionalStringIsNullWhenNotSent(): void {
		self::assertNull($this->params(values: [])->nullableString(name: 'justification'));
		self::assertSame('42', $this->params(values: ['justification' => 42])->nullableString(name: 'justification'));
		self::assertSame('', $this->params(values: ['outcome' => ''])->nullableString(name: 'outcome'));
	}//end testAnOptionalStringIsNullWhenNotSent()

	/**
	 * An optional number is null when not sent or not numeric, and an int otherwise.
	 *
	 * @return void
	 */
	public function testAnOptionalNumberIsNullWhenNotNumeric(): void {
		self::assertSame(7, $this->params(values: ['register' => '7'])->nullableInt(name: 'register'));
		self::assertNull($this->params(values: ['register' => 'seven'])->nullableInt(name: 'register'));
		self::assertNull($this->params(values: [])->nullableInt(name: 'schema'));
	}//end testAnOptionalNumberIsNullWhenNotNumeric()
}//end class
