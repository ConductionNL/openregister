<?php

/**
 * Direct tests for ViewObjectQuery::forView(): a saved view's query as an object-search query.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\View;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\View\ViewObjectQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\View\ViewObjectQuery::class)]
final class ViewObjectQueryTest extends TestCase {

	/**
	 * An empty view query is an empty object query.
	 *
	 * @return void
	 */
	public function testEmptyViewIsEmptyQuery(): void {
		$this->assertSame([], (new ViewObjectQuery())->forView([]));
	}

	/**
	 * Register and schema lists bound the query under @self, without blank ids.
	 *
	 * @return void
	 */
	public function testListsBoundTheQuery(): void {
		$query = (new ViewObjectQuery())->forView(['registers' => [6, '', null, 7], 'schemas' => ['9173'], '_register' => 99]);

		$this->assertSame(['@self' => ['register' => [6, 7], 'schema' => ['9173']]], $query);
	}

	/**
	 * Without lists, the single _register / _schema bound the query; a blank single is ignored.
	 *
	 * @return void
	 */
	public function testSingleIdsBoundTheQueryWhenNoList(): void {
		$query = (new ViewObjectQuery())->forView(['_register' => 6, '_schema' => '']);

		$this->assertSame(['@self' => ['register' => [6]]], $query);
	}

	/**
	 * Filters copy across except blank, underscore and at-sign keys.
	 *
	 * @return void
	 */
	public function testFiltersSkipReservedKeys(): void {
		$query = (new ViewObjectQuery())->forView(
			['filters' => ['status' => 'open', '_limit' => 5, '@self' => ['x'], '' => 'leeg', 0 => 'nul']]
		);

		$this->assertSame(['status' => 'open', '0' => 'nul'], $query);
	}

	/**
	 * Facet filters add their values; @self.* facets go under @self; an empty facet is skipped.
	 *
	 * @return void
	 */
	public function testFacetFiltersAddValues(): void {
		$query = (new ViewObjectQuery())->forView(
			[
				'registers'    => [6],
				'facetFilters' => ['type' => ['a' => 'klacht', 'b' => 'vraag'], '@self.organisation' => 'org-1', 'leeg' => []],
			]
		);

		$this->assertSame(
			['@self' => ['register' => [6], 'organisation' => ['org-1']], 'type' => ['klacht', 'vraag']],
			$query
		);
	}

	/**
	 * A facet on a filtered field narrows to the overlap, compared as strings.
	 *
	 * @return void
	 */
	public function testFacetOnFilteredFieldNarrowsToTheOverlap(): void {
		$query = (new ViewObjectQuery())->forView(
			['filters' => ['jaar' => [2025, 2026]], 'facetFilters' => ['jaar' => ['2026', '2027']]]
		);

		$this->assertSame(['jaar' => ['2026']], $query);
	}

	/**
	 * A facet that shares nothing with the view's own filter means the view can match nothing: null.
	 *
	 * @return void
	 */
	public function testDisjointFacetMatchesNothing(): void {
		$query = (new ViewObjectQuery())->forView(
			['filters' => ['status' => 'open'], 'facetFilters' => ['status' => ['dicht']], 'searchTerms' => 'x']
		);

		$this->assertNull($query);
	}

	/**
	 * searchTerms win over _search; a list of terms joins with spaces; the result is trimmed, blank dropped.
	 *
	 * @return void
	 */
	public function testSearchTerms(): void {
		$view = new ViewObjectQuery();

		$this->assertSame(['_search' => 'parkeren zuid'], $view->forView(['searchTerms' => ['parkeren', 'zuid'], '_search' => 'x']));
		$this->assertSame(['_search' => 'vergunning'], $view->forView(['_search' => '  vergunning ']));
		$this->assertSame([], $view->forView(['searchTerms' => '   ']));
	}
}
