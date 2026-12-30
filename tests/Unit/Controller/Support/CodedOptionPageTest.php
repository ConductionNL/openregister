<?php

/**
 * CodedOptionPageTest: one page of a vocabulary's coded options, searched and counted.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CodedOptionPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\CodedOptionPage::class)]
class CodedOptionPageTest extends TestCase {

	/**
	 * @return array<string, array{0: mixed, 1: mixed, 2: mixed, 3: array{0: int, 1: int, 2: string}}>
	 */
	public static function parameters(): array {
		return [
			'nothing given' => [null, null, null, [CodedOptionPage::LIMIT, 0, '']],
			'numeric strings' => ['25', '50', 'amst', [25, 50, 'amst']],
			'limit capped at LIMIT' => [5000, 0, '', [CodedOptionPage::LIMIT, 0, '']],
			'limit at least 1' => [0, 0, '', [1, 0, '']],
			'negative limit at least 1' => [-3, 0, '', [1, 0, '']],
			'negative offset becomes 0' => [10, -20, '', [10, 0, '']],
			'non-numeric limit and offset fall back' => ['veel', 'eerst', '', [CodedOptionPage::LIMIT, 0, '']],
			'decimal limit truncated' => ['7.9', '3.2', '', [7, 3, '']],
			'query trimmed' => [null, null, '  Utrecht ', [CodedOptionPage::LIMIT, 0, 'Utrecht']],
			'numeric query kept as text' => [null, null, 1012, [CodedOptionPage::LIMIT, 0, '1012']],
			'non-scalar query ignored' => [null, null, ['a'], [CodedOptionPage::LIMIT, 0, '']],
		];
	}//end parameters()

	/**
	 * The request parameters are clamped and normalised.
	 *
	 * @param mixed                        $limit    The limit parameter.
	 * @param mixed                        $offset   The offset parameter.
	 * @param mixed                        $query    The query parameter.
	 * @param array{0: int, 1: int, 2: string} $expected Limit, offset and query.
	 *
	 * @return void
	 */
	#[DataProvider('parameters')]
	public function testFromParametersClampsAndNormalises(mixed $limit, mixed $offset, mixed $query, array $expected): void {
		$page = CodedOptionPage::fromParameters(limit: $limit, offset: $offset, query: $query);

		$this->assertSame($expected, [$page->limit, $page->offset, $page->query]);
	}//end testFromParametersClampsAndNormalises()

	/**
	 * Numbered options for paging.
	 *
	 * @param int $count How many.
	 *
	 * @return array<int, array<string, mixed>> The options.
	 */
	private static function numbered(int $count): array {
		$options = [];
		for ($i = 1; $i <= $count; $i++) {
			$options[] = ['value' => 'c'.$i, 'label' => 'Optie '.$i];
		}

		return $options;
	}//end numbered()

	/**
	 * Without a query every option matches; the page slices and counts.
	 *
	 * @return void
	 */
	public function testPagesThroughAllOptions(): void {
		$result = (new CodedOptionPage(limit: 10, offset: 20, query: ''))->of(self::numbered(25));

		$this->assertSame(['c21', 'c22', 'c23', 'c24', 'c25'], array_column($result['results'], 'value'));
		$this->assertSame(25, $result['total']);
		$this->assertSame(10, $result['limit']);
		$this->assertSame(20, $result['offset']);
		$this->assertSame(3, $result['page']);
		$this->assertSame(3, $result['pages']);
		$this->assertTrue($result['searchHint']);
	}//end testPagesThroughAllOptions()

	/**
	 * A page that holds every option gives no search hint; an empty list has no pages.
	 *
	 * @return void
	 */
	public function testSearchHintOnlyWhenMoreThanOnePage(): void {
		$exact = (new CodedOptionPage(limit: 10, offset: 0, query: ''))->of(self::numbered(10));
		$empty = (new CodedOptionPage(limit: 10, offset: 0, query: ''))->of([]);

		$this->assertFalse($exact['searchHint']);
		$this->assertSame(1, $exact['pages']);
		$this->assertSame([], $empty['results']);
		$this->assertSame(0, $empty['total']);
		$this->assertSame(0, $empty['pages']);
		$this->assertSame(1, $empty['page']);
	}//end testSearchHintOnlyWhenMoreThanOnePage()

	/**
	 * The query matches label, notation or value, case-insensitively and multibyte-aware, and the total counts matches only.
	 *
	 * @return void
	 */
	public function testQueryMatchesLabelNotationOrValue(): void {
		$options = [
			['value' => 'gm0363', 'label' => 'Amsterdam', 'notation' => 'AMS'],
			['value' => 'gm0344', 'label' => 'Utrecht', 'notation' => 'XU9'],
			['value' => 'gm0599', 'label' => 'Rotterdam', 'notation' => 'RTM'],
			['value' => 'gm9999', 'label' => 'Élancourt', 'notation' => 'ELA'],
			['value' => 7, 'label' => ['niet', 'tekst']],
		];

		$byLabel    = (new CodedOptionPage(limit: 10, offset: 0, query: 'DAM'))->of($options);
		$byNotation = (new CodedOptionPage(limit: 10, offset: 0, query: 'xu9'))->of($options);
		$byValue    = (new CodedOptionPage(limit: 10, offset: 0, query: '0599'))->of($options);
		$multibyte  = (new CodedOptionPage(limit: 10, offset: 0, query: 'élan'))->of($options);
		$numeric    = (new CodedOptionPage(limit: 10, offset: 0, query: '7'))->of($options);

		$this->assertSame(['gm0363', 'gm0599'], array_column($byLabel['results'], 'value'));
		$this->assertSame(2, $byLabel['total']);
		$this->assertSame(['gm0344'], array_column($byNotation['results'], 'value'));
		$this->assertSame(['gm0599'], array_column($byValue['results'], 'value'));
		$this->assertSame(['gm9999'], array_column($multibyte['results'], 'value'));
		$this->assertSame([7], array_column($numeric['results'], 'value'));
	}//end testQueryMatchesLabelNotationOrValue()

	/**
	 * Matches are re-indexed, so a filtered page is a list.
	 *
	 * @return void
	 */
	public function testFilteredResultsAreAList(): void {
		$result = (new CodedOptionPage(limit: 10, offset: 0, query: 'Optie 2'))->of(self::numbered(3));

		$this->assertSame([['value' => 'c2', 'label' => 'Optie 2']], $result['results']);
		$this->assertTrue(array_is_list($result['results']));
	}//end testFilteredResultsAreAList()
}//end class
