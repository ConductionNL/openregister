<?php

/**
 * ODataQueryTranslator: OData query options become the OpenRegister search they stand for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\OData\ODataQueryTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ODataQueryTranslatorTest extends TestCase {
	private function translator(): ODataQueryTranslator {
		return new ODataQueryTranslator(properties: ['status', 'bedrag', 'naam', 'owner']);
	}

	public function testTheSpecFilterTranslatesToAPropertyAndAMetadataComparison(): void {
		$params = $this->translator()->filter(filter: "status eq 'nieuw' and created gt 2026-01-01");

		$this->assertSame(['status' => 'nieuw', '@self' => ['created' => ['gt' => '2026-01-01']]], $params);
	}

	public function testOperatorsBracketsNumbersBooleansAndQuotes(): void {
		$params = $this->translator()->filter(
			filter: "(bedrag ge 10 and bedrag lt 99.5) and naam ne 'it''s' and status eq true and id eq 'abc'"
		);

		$this->assertSame(
			[
				'bedrag' => ['gte' => 10, 'lt' => 99.5],
				'naam' => ['ne' => "it's"],
				'status' => 'true',
				'@self' => ['uuid' => 'abc'],
			],
			$params
		);
	}

	public function testADeclaredPropertyWinsOverTheMetadataNameAndDateTimesStayWhole(): void {
		$params = $this->translator()->filter(filter: "owner eq 'jan' and updated le 2026-03-18T00:00:00Z");

		$this->assertSame(['owner' => 'jan', '@self' => ['updated' => ['lte' => '2026-03-18T00:00:00Z']]], $params);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedFilters(): array {
		return [
			'or' => ["status eq 'a' or status eq 'b'", '"or" is not supported'],
			'not' => ["not status eq 'a'", '"not" is not supported'],
			'function' => ["contains(naam,'x')", 'contains() is not supported'],
			'null' => ['status eq null', 'null is not supported'],
			'unknown operator' => ["status has 'a'", '"has" is not one of'],
			'bare word' => ['status eq nieuw', 'quote a text value'],
			'unclosed quote' => ["status eq 'nieuw", 'not closed'],
			'missing bracket' => ["(status eq 'a'", 'ended where ")" was expected'],
			'trailing' => ["status eq 'a' 'b'", 'unexpected'],
			'eq twice' => ["status eq 'a' and status eq 'b'", 'cannot be combined'],
			'same bound twice' => ['bedrag gt 1 and bedrag gt 2', 'given twice'],
			'stray character' => ["status eq 'a' ; drop", 'unexpected ";"'],
			'bracket closed by a value' => ["(status eq 'a' 'b')", '$filter: missing ")"'],
			'a value where a name belongs' => ["'a' eq status", '$filter: expected a property name, got "a"'],
			'a range after eq' => ['bedrag eq 1 and bedrag gt 2', '$filter: bedrag eq cannot be combined with another comparison on bedrag'],
		];
	}

	/**
	 * @param string $filter  The filter.
	 * @param string $message A part of the refusal.
	 */
	#[DataProvider('refusedFilters')]
	public function testAFilterItCannotTranslateExactlyIsRefusedByName(string $filter, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->translator()->filter(filter: $filter);
	}

	public function testDefaultPageSizeIsOneHundredAndALargerTopIsServedInPagesOfAThousand(): void {
		$default = $this->translator()->translate(params: []);
		$large = $this->translator()->translate(params: ['$top' => '5000', '$skip' => '20', '$count' => 'true']);

		$this->assertSame(100, $default['limit']);
		$this->assertNull($default['top']);
		$this->assertSame(0, $default['params']['_offset']);
		$this->assertFalse($default['count']);
		$this->assertSame(1000, $large['limit']);
		$this->assertSame(5000, $large['top']);
		$this->assertSame(20, $large['params']['_offset']);
		$this->assertSame(1000, $large['params']['_limit']);
		$this->assertTrue($large['count']);
	}

	public function testOrderByAndSelect(): void {
		$options = $this->translator()->translate(params: ['$orderby' => 'created desc, naam', '$select' => 'naam, status,naam']);

		$this->assertSame(['@self.created' => 'DESC', 'naam' => 'ASC'], $options['params']['_order']);
		$this->assertSame(['naam', 'status'], $options['select']);
		$this->assertNull($this->translator()->select(select: '*'));
	}

	/**
	 * @return array<string, array{0: array<string, string>, 1: string}>
	 */
	public static function refusedOptions(): array {
		return [
			'negative top' => [['$top' => '-1'], '$top must be'],
			'text skip' => [['$skip' => 'ten'], '$skip must be'],
			'count word' => [['$count' => 'yes'], '$count must be'],
			'orderby direction' => [['$orderby' => 'naam sideways'], '$orderby'],
			'select path' => [['$select' => 'adres/straat'], '$select'],
		];
	}

	/**
	 * @param array<string, string> $params  The request parameters.
	 * @param string                $message A part of the refusal.
	 */
	#[DataProvider('refusedOptions')]
	public function testAMalformedOptionIsRefused(array $params, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		$this->translator()->translate(params: $params);
	}

	/**
	 * `$select` may name a property or a metadata column; a property shadows the metadata column of its name.
	 *
	 * @return void
	 */
	public function testSelectableNamesAreThePropertiesAndTheUnshadowedMetadataColumns(): void {
		$translator = $this->translator();

		$this->assertTrue($translator->isSelectable(name: 'status'));
		$this->assertTrue($translator->isSelectable(name: 'owner'));
		$this->assertTrue($translator->isSelectable(name: 'created'));
		$this->assertFalse($translator->isSelectable(name: 'onbekend'));
	}
}//end class
