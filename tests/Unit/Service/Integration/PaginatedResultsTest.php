<?php

/**
 * PaginatedResults: the paginated envelope of a provider answer, and the extra keys beside it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\PaginatedResult;
use OCA\OpenRegister\Service\Integration\PaginatedResults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The envelope of a list, an envelope or anything else, and the declared extras it leaves out.
 */
#[CoversClass(PaginatedResults::class)]
#[UsesClass(PaginatedResult::class)]
final class PaginatedResultsTest extends TestCase {

	/**
	 * A plain list becomes an envelope with its items under both keys and its count as total.
	 *
	 * @return void
	 */
	public function testAListBecomesAnEnvelope(): void {
		self::assertSame(
			expected: ['items' => ['a', 'b'], 'results' => ['a', 'b'], 'total' => 2, 'nextCursor' => null],
			actual: PaginatedResults::envelope(value: ['a', 'b'])
		);
	}//end testAListBecomesAnEnvelope()

	/**
	 * An envelope keeps its total and cursor; `results` is read when `items` is absent.
	 *
	 * @return void
	 */
	public function testAnEnvelopeKeepsItsTotalAndCursor(): void {
		self::assertSame(
			expected: ['items' => [['id' => 1]], 'results' => [['id' => 1]], 'total' => 40, 'nextCursor' => '7'],
			actual: PaginatedResults::envelope(value: ['results' => ['x' => ['id' => 1]], 'total' => '40', 'nextCursor' => 7])
		);
	}//end testAnEnvelopeKeepsItsTotalAndCursor()

	/**
	 * Something that is not an array is an empty envelope.
	 *
	 * @return void
	 */
	public function testAScalarIsAnEmptyEnvelope(): void {
		self::assertSame(
			expected: ['items' => [], 'results' => [], 'total' => 0, 'nextCursor' => null],
			actual: PaginatedResults::envelope(value: 'nothing')
		);
	}//end testAScalarIsAnEmptyEnvelope()

	/**
	 * Only declared string keys that are present and not envelope keys are carried over, in declared order.
	 *
	 * @return void
	 */
	public function testExtrasAreTheDeclaredKeysBesideTheEnvelope(): void {
		$value = ['items' => [], 'total' => 3, 'facets' => ['a' => 1], 'page' => 2, 'other' => 'x', 0 => 'zero'];

		self::assertSame(
			expected: ['page' => 2, 'facets' => ['a' => 1]],
			actual: PaginatedResults::extras(value: $value, declared: ['page', 'total', 'missing', 0, 'facets', 'items'])
		);
	}//end testExtrasAreTheDeclaredKeysBesideTheEnvelope()

	/**
	 * A list or a non-array has no extras, whatever is declared.
	 *
	 * @return void
	 */
	public function testAListOrScalarHasNoExtras(): void {
		self::assertSame(expected: [], actual: PaginatedResults::extras(value: ['page', 'facets'], declared: ['page', 0]));
		self::assertSame(expected: [], actual: PaginatedResults::extras(value: null, declared: ['page']));
	}//end testAListOrScalarHasNoExtras()

	/**
	 * A null extra value is carried over: the key is present.
	 *
	 * @return void
	 */
	public function testANullExtraIsKept(): void {
		self::assertSame(
			expected: ['page' => null],
			actual: PaginatedResults::extras(value: ['items' => [], 'page' => null], declared: ['page'])
		);
	}//end testANullExtraIsKept()
}//end class
