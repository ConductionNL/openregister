<?php

/**
 * Unit test for the results and summaries of the derived MCP tools.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Mcp\BuiltIn\DerivedToolResults;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationDigest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Long string fields of a returned object are cut at 500 bytes with an ellipsis; a search is
 * summarised by its counts, any other verb by the id of what it touched.
 */
#[CoversClass(DerivedToolResults::class)]
#[UsesClass(ToolInvocationDigest::class)]
class DerivedToolResultsTest extends TestCase {

	/**
	 * A string longer than 500 bytes is cut with an ellipsis; shorter strings and other values stay.
	 *
	 * @return void
	 */
	public function testTruncatedCutsLongStringsOnly(): void {
		$object = new class implements \JsonSerializable {
			/**
			 * The serialised object.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['long' => str_repeat('a', 501), 'edge' => str_repeat('b', 500), 'count' => 3, 'list' => ['x']];
			}//end jsonSerialize()
		};

		$result = (new DerivedToolResults())->truncated(objects: [$object]);

		$this->assertCount(1, $result);
		$this->assertSame(str_repeat('a', 500) . '…', $result[0]['long']);
		$this->assertSame(str_repeat('b', 500), $result[0]['edge']);
		$this->assertSame(3, $result[0]['count']);
		$this->assertSame(['x'], $result[0]['list']);
	}//end testTruncatedCutsLongStringsOnly()

	/**
	 * A search is summarised by the number of results, the total and whether more follow.
	 *
	 * @return void
	 */
	public function testSearchSummaryCounts(): void {
		$summary = (new DerivedToolResults())->summary(verb: 'search', result: ['results' => [[], []], 'total' => 9, 'hasMore' => true]);

		$this->assertSame(['isError' => false, 'count' => 2, 'total' => 9, 'hasMore' => true], $summary);
	}//end testSearchSummaryCounts()

	/**
	 * An empty search answer counts zero and leaves total and hasMore null.
	 *
	 * @return void
	 */
	public function testEmptySearchSummary(): void {
		$summary = (new DerivedToolResults())->summary(verb: 'search', result: []);

		$this->assertSame(['isError' => false, 'count' => 0, 'total' => null, 'hasMore' => null], $summary);
	}//end testEmptySearchSummary()

	/**
	 * Any other verb is summarised by the id of the object it touched.
	 *
	 * @return void
	 */
	public function testOtherVerbSummaryNamesTheId(): void {
		$summary = (new DerivedToolResults())->summary(verb: 'create', result: ['id' => 'abc-123', 'title' => 'x']);

		$this->assertSame(['isError' => false, 'id' => 'abc-123'], $summary);
	}//end testOtherVerbSummaryNamesTheId()
}//end class
