<?php

/**
 * SearchTrailStatsPages: the paged statistics lists of the search-trail analytics.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a helper split out of SearchTrailController.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Controller\Support\SearchTrailQueryParams;
use OCA\OpenRegister\Controller\Support\SearchTrailStatsPages;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SearchTrailStatsPages.
 */
final class SearchTrailStatsPagesTest extends TestCase {

	/**
	 * @var SearchTrailServiceInterface&MockObject
	 */
	private SearchTrailServiceInterface&MockObject $service;

	private SearchTrailStatsPages $pages;

	protected function setUp(): void {
		$this->service = $this->createMock(SearchTrailServiceInterface::class);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);
		$request->method('getRequestUri')->willReturn('https://x/api/search-trails?_page=1');
		$this->pages = new SearchTrailStatsPages(service: $this->service, queryParams: new SearchTrailQueryParams(request: $request));
	}

	public function testPaginateAddsTheNextLink(): void {
		$envelope = $this->pages->paginate(results: [1, 2], window: new ResultWindow(total: 4, limit: 2, offset: 0, page: 1));

		$this->assertSame([1, 2], $envelope['results']);
		$this->assertSame(4, $envelope['total']);
		$this->assertSame('https://x/api/search-trails?_page=2', $envelope['next']);
	}

	public function testPopularTermsCarryCountAndPeriod(): void {
		$this->service->expects($this->once())->method('getPopularSearchTerms')
			->with($this->anything(), 5)
			->willReturn(['terms' => ['a', 'b'], 'total_unique_terms' => 2, 'total_searches' => 9, 'period' => 'p']);

		$page = $this->pages->popularTermsPage(query: ['statsLimit' => '5']);

		$this->assertSame(['a', 'b'], $page['results']);
		$this->assertSame(2, $page['total']);
		$this->assertSame(9, $page['total_searches']);
		$this->assertSame('p', $page['period']);
	}

	public function testRegisterSchemaDefaultsMissingMeta(): void {
		$this->service->method('getRegisterSchemaStatistics')->with(null, null)->willReturn(['statistics' => [['r' => 1]]]);

		$page = $this->pages->registerSchemaPage(query: ['statsLimit' => 20, 'from' => null, 'to' => null]);

		$this->assertSame([['r' => 1]], $page['results']);
		$this->assertSame(0, $page['total_searches']);
		$this->assertNull($page['period']);
	}

	public function testStructuredUserAgentsCarryTheBrowserBreakdown(): void {
		$this->service->method('getUserAgentStatistics')->willReturn([
			'user_agents' => ['x' => 'ua1'], 'total_user_agents' => 1, 'period' => 'p', 'browser_distribution' => ['Firefox' => 1],
		]);

		$page = $this->pages->userAgentPage(query: ['statsLimit' => 10]);

		$this->assertSame(['ua1'], $page['results']);
		$this->assertSame('p', $page['period']);
		$this->assertSame(['Firefox' => 1], $page['browser_breakdown']);
		$this->assertSame(0, $page['total_searches']);
	}

	public function testStructuredUserAgentsWithoutBreakdown(): void {
		$this->service->method('getUserAgentStatistics')->willReturn(['user_agents' => 'bad', 'browser_distribution' => []]);

		$page = $this->pages->userAgentPage(query: ['statsLimit' => 10]);

		$this->assertSame([], $page['results']);
		$this->assertArrayNotHasKey('browser_breakdown', $page);
	}

	public function testAPlainUserAgentListIsPagedAsIs(): void {
		$this->service->method('getUserAgentStatistics')->willReturn(['k' => 'ua1', 'l' => 'ua2']);

		$page = $this->pages->userAgentPage(query: ['statsLimit' => 10]);

		$this->assertSame(['ua1', 'ua2'], $page['results']);
		$this->assertSame(2, $page['total']);
		$this->assertArrayNotHasKey('period', $page);
	}
}
