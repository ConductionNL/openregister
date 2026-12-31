<?php

/**
 * Unit tests for DerivedToolResults: long strings truncated for the model, and the per-verb result summary.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use JsonSerializable;
use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolResults;
use PHPUnit\Framework\TestCase;

/**
 * truncated() and both branches of summary().
 */
class DerivedToolResultsTest extends TestCase {

	/**
	 * A serialisable object holding the given fields.
	 *
	 * @param array<string, mixed> $fields The fields.
	 *
	 * @return JsonSerializable The object.
	 */
	private function objectWith(array $fields): JsonSerializable {
		return new class($fields) implements JsonSerializable {

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $fields The fields.
			 */
			public function __construct(private readonly array $fields) {
			}//end __construct()

			/**
			 * The fields.
			 *
			 * @return array<string, mixed> The fields.
			 */
			public function jsonSerialize(): array {
				return $this->fields;
			}//end jsonSerialize()
		};
	}//end objectWith()

	/**
	 * Strings over 500 bytes are cut to 500 and marked; shorter strings and other values are kept, per object.
	 *
	 * @return void
	 */
	public function testTruncatesLongStringsOnly(): void {
		$long    = str_repeat(string: 'a', times: 501);
		$exact   = str_repeat(string: 'b', times: 500);
		$objects = [
			$this->objectWith(fields: ['title' => $long, 'code' => $exact, 'count' => 7, 'tags' => [$long]]),
			$this->objectWith(fields: ['title' => 'short']),
		];

		$result = (new DerivedToolResults())->truncated(objects: $objects);

		$this->assertSame(expected: str_repeat(string: 'a', times: 500) . '…', actual: $result[0]['title']);
		$this->assertSame(expected: $exact, actual: $result[0]['code']);
		$this->assertSame(expected: 7, actual: $result[0]['count']);
		$this->assertSame(expected: [$long], actual: $result[0]['tags']);
		$this->assertSame(expected: ['title' => 'short'], actual: $result[1]);
	}//end testTruncatesLongStringsOnly()

	/**
	 * A search is summarised by its count, total and hasMore.
	 *
	 * @return void
	 */
	public function testSearchSummary(): void {
		$summary = (new DerivedToolResults())->summary(verb: 'search', result: ['results' => [1, 2, 3], 'total' => 40, 'hasMore' => true]);

		$this->assertSame(expected: ['isError' => false, 'count' => 3, 'total' => 40, 'hasMore' => true], actual: $summary);
	}//end testSearchSummary()

	/**
	 * A search result without its fields counts zero and leaves total and hasMore null.
	 *
	 * @return void
	 */
	public function testEmptySearchSummary(): void {
		$summary = (new DerivedToolResults())->summary(verb: 'search', result: []);

		$this->assertSame(expected: ['isError' => false, 'count' => 0, 'total' => null, 'hasMore' => null], actual: $summary);
	}//end testEmptySearchSummary()

	/**
	 * Any other verb is summarised by the id it touched.
	 *
	 * @return void
	 */
	public function testOtherVerbSummarisesTheId(): void {
		$results = new DerivedToolResults();

		$this->assertSame(expected: ['isError' => false, 'id' => 'abc'], actual: $results->summary(verb: 'get', result: ['id' => 'abc', 'results' => [1]]));
		$this->assertSame(expected: ['isError' => false, 'id' => null], actual: $results->summary(verb: 'delete', result: []));
	}//end testOtherVerbSummarisesTheId()

}//end class
