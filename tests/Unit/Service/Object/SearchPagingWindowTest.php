<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SearchPaging;
use PHPUnit\Framework\TestCase;

/**
 * The page window a list request asks for.
 *
 * @spec openspec/changes/api-test-coverage/specs/api-test-coverage/spec.md#requirement-pagination-sorting-and-filtering-tests-on-all-list-endpoints
 */
final class SearchPagingWindowTest extends TestCase {
	/**
	 * An offset from the query string is answered as a number.
	 *
	 * @return void
	 */
	public function testAnOffsetFromTheQueryStringIsANumber(): void {
		$window = (new SearchPaging())->window(['_limit' => '10', '_offset' => '10']);

		$this->assertSame(['limit' => 10, 'offset' => 10, 'page' => 2], $window);
	}//end testAnOffsetFromTheQueryStringIsANumber()

	/**
	 * A page gives the offset.
	 *
	 * @return void
	 */
	public function testAPageGivesTheOffset(): void {
		$window = (new SearchPaging())->window(['_limit' => '10', '_page' => '3']);

		$this->assertSame(['limit' => 10, 'offset' => 20, 'page' => 3], $window);
	}//end testAPageGivesTheOffset()

	/**
	 * A value that is not a number is left as it came.
	 *
	 * @return void
	 */
	public function testANonNumericOffsetIsLeftAsItCame(): void {
		$window = (new SearchPaging())->window(['_limit' => '10', '_offset' => 'abc']);

		$this->assertSame('abc', $window['offset']);
	}//end testANonNumericOffsetIsLeftAsItCame()
}//end class
