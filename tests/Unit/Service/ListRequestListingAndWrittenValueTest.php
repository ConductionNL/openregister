<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of the GraphQL ListRequest parameter mapping (paging, search,
 * fuzzy, order, facets, filter, @self filter, groupBy, aggregation name,
 * property filter), FileExtractionListing's PHP-side sort and cut decisions,
 * and ExampleSetWrittenValue stillHolds/undone/recordedRows.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Controller\Support\FileExtractionListing;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue;
use OCA\OpenRegister\Service\GraphQL\ListRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\GraphQL\ListRequest::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\FileExtractionListing::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ListRequestListingAndWrittenValueTest extends TestCase {

	private const PREFIX = 'example-set-secret:sha256:';

	private function request(array $args, ?Register $register = null): ListRequest {
		return new ListRequest(new Schema(), $register, $args);
	}//end request()

	public function testDefaultsGivePagingOnly(): void {
		$request = $this->request([]);

		$this->assertNull($request->registerId());
		$this->assertSame(['_limit' => 20, '_offset' => 0], $request->requestParams());
		$this->assertNull($request->groupBy());
		$this->assertNull($request->aggregationName());
		$this->assertSame([], $request->propertyFilter());
	}//end testDefaultsGivePagingOnly()

	public function testEveryArgumentMapsToItsParameter(): void {
		$register = new Register();
		$register->setId(9);
		$request = $this->request(
			[
				'first'      => 5,
				'offset'     => 10,
				'search'     => 'park',
				'fuzzy'      => true,
				'sort'       => ['field' => 'name', 'order' => 'desc'],
				'facets'     => ['status', 'type'],
				'filter'     => ['status' => 'open', 0 => 'x', '' => 'y'],
				'selfFilter' => ['owner' => 'anna', 'organisation' => null],
			],
			$register
		);

		$this->assertSame(9, $request->registerId());
		$this->assertSame(
			[
				'_limit'   => 5,
				'_offset'  => 10,
				'_search'  => 'park',
				'_fuzzy'   => 'true',
				'_order'   => '[{"field":"name","direction":"DESC"}]',
				'_facets'  => 'status,type',
				'status'   => 'open',
				0          => 'x',
				''         => 'y',
				'@self'    => ['owner' => 'anna'],
			],
			$request->requestParams()
		);
		$this->assertSame(['status' => 'open'], $request->propertyFilter());
	}//end testEveryArgumentMapsToItsParameter()

	public function testOrderDefaultsToAscendingAndFuzzyNeedsTrue(): void {
		$params = $this->request(
			['sort' => ['field' => 'name'], 'fuzzy' => 'true', 'facets' => [], 'filter' => 'x', 'selfFilter' => 'y']
		)->requestParams();

		$this->assertSame(['_limit' => 20, '_offset' => 0, '_order' => '[{"field":"name","direction":"ASC"}]'], $params);
	}//end testOrderDefaultsToAscendingAndFuzzyNeedsTrue()

	public function testGroupByAndAggregationNeedANonEmptyName(): void {
		$this->assertNull($this->request(['groupBy' => ['field' => '']])->groupBy());
		$this->assertNull($this->request(['groupBy' => 'status'])->groupBy());
		$this->assertSame(['field' => 'status'], $this->request(['groupBy' => ['field' => 'status']])->groupBy());

		$this->assertNull($this->request(['aggregation' => ''])->aggregationName());
		$this->assertNull($this->request(['aggregation' => 4])->aggregationName());
		$this->assertSame('perStatus', $this->request(['aggregation' => 'perStatus'])->aggregationName());
	}//end testGroupByAndAggregationNeedANonEmptyName()

	private function listing(array $params): FileExtractionListing {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		return new FileExtractionListing($request);
	}//end listing()

	public function testListingSortsAndCutsInPhpOnlyWhenTheDatabaseCannot(): void {
		$plain = $this->listing([]);
		$this->assertSame([50, 0, null], [$plain->limit, $plain->offset, $plain->searchTerm]);
		$this->assertFalse($plain->sortsInPhp());
		$this->assertFalse($plain->cutsInPhp());
		$this->assertSame('extractedAt', $plain->databaseSort());

		$plain->restrict(true);
		$this->assertTrue($plain->isRestricted());
		$this->assertTrue($plain->cutsInPhp());
		$this->assertSame('extractedAt', $plain->databaseSort());

		$byName = $this->listing(['sort' => 'fileName', 'search' => '']);
		$this->assertNull($byName->searchTerm);
		$this->assertSame('fileName', $byName->databaseSort());

		foreach (['riskLevel', 'entityCount'] as $sort) {
			$listing = $this->listing(['sort' => $sort, 'search' => 'bsn', 'limit' => '5']);
			$this->assertTrue($listing->sortsInPhp(), $sort);
			$this->assertTrue($listing->cutsInPhp(), $sort);
			$this->assertFalse($listing->isRestricted());
			$this->assertSame('extractedAt', $listing->databaseSort(), $sort);
			$this->assertSame(['bsn', 5], [$listing->searchTerm, $listing->limit]);
		}
	}//end testListingSortsAndCutsInPhpOnlyWhenTheDatabaseCannot()

	public function testStillHoldsComparesPlainAndFingerprintedValues(): void {
		$value = new ExampleSetWrittenValue();
		$print = self::PREFIX . hash('sha256', 'https://x/s/abc');

		$this->assertTrue($value->stillHolds(['found' => true, 'value' => 'a'], 'a'));
		$this->assertFalse($value->stillHolds(['found' => true, 'value' => 'b'], 'a'));
		$this->assertFalse($value->stillHolds(['found' => false, 'value' => 'a'], 'a'));
		$this->assertTrue($value->stillHolds(['found' => true, 'value' => 'https://x/s/abc'], $print));
		$this->assertFalse($value->stillHolds(['found' => true, 'value' => 'https://x/s/other'], $print));
		$this->assertFalse($value->stillHolds(['found' => false, 'value' => 'https://x/s/abc'], $print));
		$this->assertFalse($value->stillHolds(['found' => true, 'value' => ['https://x/s/abc']], $print));
	}//end testStillHoldsComparesPlainAndFingerprintedValues()

	public function testUndoneNeedsTheSamePresenceAndValue(): void {
		$value = new ExampleSetWrittenValue();

		$this->assertTrue($value->undone(['found' => true, 'value' => 'old'], ['had' => true, 'old' => 'old']));
		$this->assertFalse($value->undone(['found' => true, 'value' => 'new'], ['had' => true, 'old' => 'old']));
		$this->assertTrue($value->undone(['found' => false, 'value' => null], ['had' => false, 'old' => null]));
		$this->assertTrue($value->undone(['found' => true, 'value' => null], ['had' => 0, 'old' => null]));
		$this->assertTrue($value->undone(['found' => false, 'value' => null], ['had' => true, 'old' => null]));
		$this->assertFalse($value->undone(['found' => false, 'value' => null], ['had' => true, 'old' => 'old']));
		$this->assertFalse($value->undone(['found' => true, 'value' => 'old'], ['had' => false, 'old' => 'old']));
	}//end testUndoneNeedsTheSamePresenceAndValue()

	public function testRecordedRowsFingerprintOnlyAccessLinkUrls(): void {
		$value  = new ExampleSetWrittenValue();
		$change = [
			'set' => [
				'link'  => '{{ accessLink:doc.url }}',
				'tight' => '{{accessLink:doc.url}}',
				'token' => '{{ accessLink:doc.token }}',
				'name'  => 'x',
			],
		];
		$rows   = [
			['path' => 'link', 'new' => 'https://x/s/abc', 'old' => null],
			['path' => 'tight', 'new' => 'https://x/s/def'],
			['path' => 'token', 'new' => 'abc'],
			['path' => 'name', 'new' => 'x'],
			['path' => 'link2', 'new' => 'y'],
			['path' => 'link', 'new' => ['not', 'a', 'string']],
		];

		$this->assertSame(
			[
				['path' => 'link', 'new' => self::PREFIX . hash('sha256', 'https://x/s/abc'), 'old' => null],
				['path' => 'tight', 'new' => self::PREFIX . hash('sha256', 'https://x/s/def')],
				['path' => 'token', 'new' => 'abc'],
				['path' => 'name', 'new' => 'x'],
				['path' => 'link2', 'new' => 'y'],
				['path' => 'link', 'new' => ['not', 'a', 'string']],
			],
			$value->recordedRows($change, $rows)
		);
	}//end testRecordedRowsFingerprintOnlyAccessLinkUrls()
}//end class
