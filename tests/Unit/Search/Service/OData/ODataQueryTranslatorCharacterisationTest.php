<?php

/**
 * What ODataQueryTranslator answers for each kind of filter, order and paging option, refusals included.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\OData\ODataQueryTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the translator's answers, so a restructuring cannot change one.
 *
 * @covers \OCA\OpenRegister\Search\Service\OData\ODataQueryTranslator
 * @covers \OCA\OpenRegister\Search\Service\OData\ODataFilterLexer
 */
class ODataQueryTranslatorCharacterisationTest extends TestCase {

	/**
	 * A translator over a schema with these properties; `owner` shadows the metadata column.
	 *
	 * @return ODataQueryTranslator
	 */
	private function translator(): ODataQueryTranslator {
		return new ODataQueryTranslator(properties: ['status', 'bedrag', 'naam', 'owner', '_limit']);
	}//end translator()

	/**
	 * Filters and the search parameters each stands for.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function filters(): array {
		return [
			'empty' => ['', []],
			'text eq' => ["naam eq 'O''Brien'", ['naam' => "O'Brien"]],
			'int' => ['bedrag gt 10', ['bedrag' => ['gt' => 10]]],
			'negative float' => ['bedrag le -1.5', ['bedrag' => ['lte' => -1.5]]],
			'range' => ['bedrag ge 1 and bedrag lt 5', ['bedrag' => ['gte' => 1, 'lt' => 5]]],
			'true' => ['status eq true', ['status' => 'true']],
			'FALSE' => ['status ne FALSE', ['status' => ['ne' => 'false']]],
			'date' => ['created gt 2026-01-02T03:04:05Z', ['@self' => ['created' => ['gt' => '2026-01-02T03:04:05Z']]]],
			'metadata eq' => ["id eq 'abc' and naam eq 'x'", ['@self' => ['uuid' => 'abc'], 'naam' => 'x']],
			'shadowed metadata' => ["owner eq 'piet'", ['owner' => 'piet']],
			'brackets' => ["(naam eq 'a' and (bedrag gt 1)) and status eq 'open'", ['naam' => 'a', 'bedrag' => ['gt' => 1], 'status' => 'open']],
			'operator case' => ["naam EQ 'a'", ['naam' => 'a']],
			'property named like a paging key' => ['_limit eq 3', ['_limit' => 3]],
		];
	}//end filters()

	/**
	 * Each filter stands for its search parameters.
	 *
	 * @param string               $filter   The filter.
	 * @param array<string, mixed> $expected The search parameters.
	 *
	 * @return void
	 */
	#[DataProvider('filters')]
	public function testAFilterStandsForItsParameters(string $filter, array $expected): void {
		$this->assertSame($expected, $this->translator()->filter(filter: $filter));
	}//end testAFilterStandsForItsParameters()

	/**
	 * Filters refused, and the message each refusal carries.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedFilters(): array {
		return [
			'or' => ["naam eq 'a' or naam eq 'b'", '$filter: "or" is not supported; send one request per alternative'],
			'trailing' => ["naam eq 'a' )", '$filter: unexpected ")"'],
			'unclosed bracket' => ["(naam eq 'a'", '$filter: ended where ")" was expected'],
			'wrong close' => ["(naam eq 'a' ,", '$filter: missing ")"'],
			'not a name' => ["'a' eq naam", '$filter: expected a property name, got "a"'],
			'not' => ["not naam eq 'a'", '$filter: "not" is not supported here'],
			'function' => ["contains(naam, 'a')", '$filter: the function contains() is not supported'],
			'unknown operator' => ["naam has 'a'", '$filter: "has" is not one of eq, ne, gt, ge, lt, le'],
			'no operator' => ['naam', '$filter: ended where an operator was expected'],
			'no value' => ['naam eq', '$filter: ended where a value was expected'],
			'null' => ['naam eq null', '$filter: comparing with null is not supported'],
			'bare word' => ['naam eq piet', '$filter: "piet" is not a value; quote a text value as \'...\''],
			'bracket value' => ['naam eq (', '$filter: "(" is not a value; quote a text value as \'...\''],
			'bad character' => ['naam eq #', '$filter: unexpected "#"'],
			'unclosed quote' => ["naam eq 'a", '$filter: a quoted value is not closed'],
			'eq twice' => ["naam eq 'a' and naam eq 'b'", '$filter: naam eq cannot be combined with another comparison on naam'],
			'eq after range' => ['bedrag gt 1 and bedrag eq 2', '$filter: bedrag eq cannot be combined with another comparison on bedrag'],
			'range after eq' => ['bedrag eq 1 and bedrag gt 2', '$filter: bedrag eq cannot be combined with another comparison on bedrag'],
			'range twice' => ['bedrag gt 1 and bedrag gt 2', '$filter: bedrag gt is given twice'],
			'metadata twice' => ["id eq 'a' and id eq 'b'", '$filter: id eq cannot be combined with another comparison on id'],
		];
	}//end refusedFilters()

	/**
	 * Each refused filter is refused with its message.
	 *
	 * @param string $filter  The filter.
	 * @param string $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedFilters')]
	public function testARefusedFilterNamesWhy(string $filter, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->translator()->filter(filter: $filter);
	}//end testARefusedFilterNamesWhy()

	/**
	 * Translating a whole request: paging, filter, order, select and count together.
	 *
	 * @return void
	 */
	public function testAWholeRequestIsTranslated(): void {
		$answer = $this->translator()->translate(
			params: [
				'$top' => '5000',
				'$skip' => ' 20 ',
				'$filter' => '_limit eq 3 and bedrag gt 1',
				'$orderby' => 'naam desc, created',
				'$select' => 'naam, bedrag, naam',
				'$count' => 'TRUE',
			]
		);

		$this->assertSame(
			[
				'params' => [
					'_limit' => ODataQueryTranslator::MAX_PAGE_SIZE,
					'bedrag' => ['gt' => 1],
					'_offset' => 20,
					'_order' => ['naam' => 'DESC', '@self.created' => 'ASC'],
				],
				'top' => 5000,
				'skip' => 20,
				'limit' => ODataQueryTranslator::MAX_PAGE_SIZE,
				'select' => ['naam', 'bedrag'],
				'count' => true,
			],
			$answer
		);
	}//end testAWholeRequestIsTranslated()

	/**
	 * Without options the default page is served and nothing is ordered or selected.
	 *
	 * @return void
	 */
	public function testAnEmptyRequestServesTheDefaultPage(): void {
		$this->assertSame(
			[
				'params' => ['_limit' => ODataQueryTranslator::DEFAULT_PAGE_SIZE, '_offset' => 0],
				'top' => null,
				'skip' => 0,
				'limit' => ODataQueryTranslator::DEFAULT_PAGE_SIZE,
				'select' => null,
				'count' => false,
			],
			$this->translator()->translate(params: ['$select' => '*', '$count' => ''])
		);
	}//end testAnEmptyRequestServesTheDefaultPage()

	/**
	 * Requests refused, and the message each refusal carries; the first malformed option is the one named.
	 *
	 * @return array<string, array{0: array<string, string>, 1: string}>
	 */
	public static function refusedRequests(): array {
		return [
			'top' => [['$top' => '-1', '$filter' => '#'], '$top must be a non-negative whole number'],
			'skip' => [['$skip' => 'x'], '$skip must be a non-negative whole number'],
			'filter before order' => [['$filter' => '#', '$orderby' => 'a b c'], '$filter: unexpected "#"'],
			'order before select' => [['$orderby' => 'naam up', '$select' => 'a-b'], '$orderby: "naam up" is not "<property> asc|desc"'],
			'order with three parts' => [['$orderby' => 'naam asc x'], '$orderby: "naam asc x" is not "<property> asc|desc"'],
			'order on a non-name' => [['$orderby' => '1naam'], '$orderby: "1naam" is not "<property> asc|desc"'],
			'select' => [['$select' => 'naam, a-b'], '$select: "a-b" is not a property name'],
			'count' => [['$count' => 'yes'], '$count must be true or false'],
		];
	}//end refusedRequests()

	/**
	 * Each refused request is refused with its message.
	 *
	 * @param array<string, string> $params  The request parameters.
	 * @param string                $message The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedRequests')]
	public function testARefusedRequestNamesWhy(array $params, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->translator()->translate(params: $params);
	}//end testARefusedRequestNamesWhy()
}//end class
