<?php

/**
 * SearchSnippetAttacher::asked: the `_snippet` flag is on for true, 1, "true" (any case) and "1",
 * and only with a non-blank search term.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchSnippetAttacher::class)]
final class SearchSnippetAttacherAskedTest extends TestCase {

	/**
	 * The cases: query, whether snippets are asked for.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function cases(): array {
		return [
			'no flag'              => [['_search' => 'x'], false],
			'flag true'            => [['_snippet' => true, '_search' => 'x'], true],
			'flag 1'               => [['_snippet' => 1, '_search' => 'x'], true],
			'flag "true"'          => [['_snippet' => 'true', '_search' => 'x'], true],
			'flag "TRUE"'          => [['_snippet' => 'TRUE', '_search' => 'x'], true],
			'flag "1"'             => [['_snippet' => '1', '_search' => 'x'], true],
			'flag "yes"'           => [['_snippet' => 'yes', '_search' => 'x'], false],
			'flag 2'               => [['_snippet' => 2, '_search' => 'x'], false],
			'flag false'           => [['_snippet' => false, '_search' => 'x'], false],
			'no search'            => [['_snippet' => true], false],
			'blank search'         => [['_snippet' => true, '_search' => '  '], false],
			'search not a string'  => [['_snippet' => true, '_search' => ['x']], false],
		];
	}//end cases()

	/**
	 * Each query is judged as before the flag test was split out.
	 *
	 * @param array<string, mixed> $query    The query.
	 * @param bool                 $expected Whether snippets are asked for.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testAsked(array $query, bool $expected): void {
		self::assertSame(expected: $expected, actual: SearchSnippetAttacher::asked(query: $query));
	}//end testAsked()
}//end class
