<?php

/**
 * Unit test for ViewFilterCollector.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ViewFilterCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ViewFilterCollector::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
class ViewFilterCollectorTest extends TestCase {

	/**
	 * The collector under test.
	 *
	 * @var ViewFilterCollector
	 */
	private ViewFilterCollector $collector;

	protected function setUp(): void {
		$this->collector = new ViewFilterCollector();
	}

	public function testAViewWithoutFiltersLeavesTheCollectionAlone(): void {
		$collected = ['status' => ['open']];

		self::assertSame(expected: $collected, actual: $this->collector->collect(collected: $collected, viewQuery: null));
		self::assertSame(expected: $collected, actual: $this->collector->collect(collected: $collected, viewQuery: ['filters' => 'nope']));
	}

	public function testAScalarFilterBecomesOneValueAndAListStaysAList(): void {
		$collected = $this->collector->collect(
			collected: [],
			viewQuery: ['filters' => ['status' => 'open', 'kind' => ['a', 'b']]]
		);

		self::assertSame(expected: ['status' => ['open'], 'kind' => ['a', 'b']], actual: $collected);
	}

	public function testControlKeysAndEmptyValuesNeverFilter(): void {
		$collected = $this->collector->collect(
			collected: [],
			viewQuery: ['filters' => ['_limit' => 5, '@self' => ['x' => 1], 'empty' => '', 'none' => null, 'list' => [], 'kept' => 'yes']]
		);

		self::assertSame(expected: ['kept' => ['yes']], actual: $collected);
	}

	public function testSeveralViewsOnOnePropertyAreOredWithoutDuplicates(): void {
		$first  = $this->collector->collect(collected: [], viewQuery: ['filters' => ['status' => ['open', 'new']]]);
		$second = $this->collector->collect(collected: $first, viewQuery: ['filters' => ['status' => ['new', 'closed']]]);

		self::assertSame(expected: ['status' => ['open', 'new', 'closed']], actual: $second);
	}

	public function testBoundReplacesWhatTheCallerSentAndUnwrapsASingleValue(): void {
		$bounded = $this->collector->bound(
			query: ['status' => ['closed', 'open'], 'kind' => 'z', 'free' => 'kept'],
			viewFilters: ['status' => ['open'], 'kind' => ['a', 'b']]
		);

		self::assertSame(expected: ['status' => 'open', 'kind' => ['a', 'b'], 'free' => 'kept'], actual: $bounded);
	}
}
