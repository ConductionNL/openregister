<?php

/**
 * Search pagination by page or by offset, with next and prev links only where they apply.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Controller\Support\ResultWindow;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Service\Object\PaginationLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The zoeken-filteren pagination scenarios: the query offset, the response
 * envelope and the navigation links, each read from the class that owns it.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ResultWindow::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\PaginationLinks::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SearchPaginationScenarioTest extends TestCase {

	/**
	 * The row offset MagicSearchHandler sends to the database for a query.
	 *
	 * @param array<string, mixed> $query The search query.
	 * @param int|null             $limit The normalised limit.
	 *
	 * @return int|null
	 */
	private function offsetFor(array $query, ?int $limit): ?int {
		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod(MagicSearchHandler::class, 'pageOffset');

		return $method->invoke($handler, $query, $limit);
	}//end offsetFor()

	/**
	 * Page 2 of 30 starts at row 30, and the envelope reports total 150, page 2 of 5.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-page-based-pagination
	 *
	 * @return void
	 */
	public function testPageTwoStartsAtOffsetThirtyAndReportsFivePages(): void {
		$this->assertSame(30, $this->offsetFor(['_page' => '2', '_limit' => '30'], 30));

		$envelope = (new ResultWindow(total: 150, limit: 30, offset: 0, page: 2))->over(results: array_fill(0, 30, []));

		$this->assertSame(150, $envelope['total']);
		$this->assertSame(2, $envelope['page']);
		$this->assertEquals(5, $envelope['pages']);
		$this->assertSame(30, $envelope['limit']);
		$this->assertSame(30, $envelope['offset']);
	}//end testPageTwoStartsAtOffsetThirtyAndReportsFivePages()

	/**
	 * `_offset=60&_limit=30` starts at row 60 (objects 61-90), reads as page 3 and links both ways.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-offset-based-pagination
	 *
	 * @return void
	 */
	public function testAnOffsetStartsThereAndLinksBothWays(): void {
		$this->assertSame(60, $this->offsetFor(['_offset' => '60', '_limit' => '30', '_page' => '9'], 30));

		$envelope = (new ResultWindow(total: 150, limit: 30, offset: 60, page: 1))->over(results: array_fill(0, 30, []));
		$this->assertSame(60, $envelope['offset']);
		$this->assertEquals(3, $envelope['page']);

		$links = (new PaginationLinks(uri: '/api/objects/1/2?_offset=60&_limit=30'))->around(page: (int)$envelope['page'], pages: (int)$envelope['pages']);
		$this->assertSame(['next', 'prev'], array_keys($links));
		$this->assertStringContainsString('page=4', $links['next']);
		$this->assertStringContainsString('page=2', $links['prev']);
	}//end testAnOffsetStartsThereAndLinksBothWays()

	/**
	 * Twenty results under a limit of 30 are one page, and get neither link.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-pagination-urls-generated-only-when-needed
	 *
	 * @return void
	 */
	public function testOnePageGetsNoLinks(): void {
		$envelope = (new ResultWindow(total: 20, limit: 30, offset: 0, page: 1))->over(results: array_fill(0, 20, []));
		$this->assertEquals(1, $envelope['pages']);

		$this->assertSame([], (new PaginationLinks(uri: '/api/objects/1/2?_limit=30'))->around(page: 1, pages: (int)$envelope['pages']));
	}//end testOnePageGetsNoLinks()

	/**
	 * A hundred results under a limit of 30 on page 1: only `next`, to page 2.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-first-page-has-no-prev-url
	 *
	 * @return void
	 */
	public function testTheFirstPageLinksOnlyForward(): void {
		$envelope = (new ResultWindow(total: 100, limit: 30, offset: 0, page: 1))->over(results: array_fill(0, 30, []));
		$this->assertEquals(4, $envelope['pages']);

		$links = (new PaginationLinks(uri: '/api/objects/1/2?_limit=30&_page=1'))->around(page: 1, pages: (int)$envelope['pages']);

		$this->assertSame(['next' => '/api/objects/1/2?_limit=30&_page=2'], $links);
	}//end testTheFirstPageLinksOnlyForward()
}//end class
