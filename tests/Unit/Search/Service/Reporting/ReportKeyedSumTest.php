<?php

/**
 * Unit tests for ReportKeyedSum: the keyed, weighted sum over another schema's objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportKeyedSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportKeyedSum::class)]
#[CoversClass(ReportObjectMetrics::class)]
final class ReportKeyedSumTest extends TestCase {

	private ReportRowReader&MockObject $reader;

	/** @var array<string, list<array<string, mixed>>> The rows each schema answers. */
	private array $rows = [];

	/** @var list<array{schema: string, filter: array<string, mixed>, fields: list<string>}> */
	private array $reads = [];

	private const LOOKUP = [
		'schema'     => 'ledger-line',
		'key'        => 'glAccountNumber',
		'foreignKey' => 'accountNumber',
		'field'      => 'amount',
		'weight'     => 'allocationPercentage',
		'divisor'    => 100,
	];

	protected function setUp(): void {
		$this->reader = $this->createMock(ReportRowReader::class);
		$this->reader->method('pair')->willReturnCallback(
			static function (string $registerRef, string $schemaRef): array {
				$register = new Register();
				$register->setSlug($registerRef);
				$schema = new Schema();
				$schema->setSlug($schemaRef);
				return [$register, $schema];
			}
		);
		$this->reader->method('rows')->willReturnCallback(
			function (Register $register, Schema $schema, array $filter, array $fields): \Generator {
				$this->reads[] = ['schema' => (string) $schema->getSlug(), 'filter' => $filter, 'fields' => $fields];
				yield from ($this->rows[(string) $schema->getSlug()] ?? []);
			}
		);
	}

	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'finance', 'schema' => 'mapping']],
			section: []
		);
	}

	public function testSumsTheMatchingLinesWeightedPerGroup(): void {
		$this->rows['mapping'] = [
			['glAccountNumber' => '4000', 'allocationPercentage' => 50, 'programmeCode' => 'P1'],
			['glAccountNumber' => '4000', 'allocationPercentage' => 50, 'programmeCode' => 'P2'],
			['glAccountNumber' => '4100', 'allocationPercentage' => 100, 'programmeCode' => 'P1'],
		];
		$this->rows['ledger-line'] = [
			['accountNumber' => '4000', 'amount' => 200],
			['accountNumber' => '4000', 'amount' => '100.5'],
			['accountNumber' => '4100', 'amount' => 40],
			['accountNumber' => '9999', 'amount' => 1000],
		];

		$sums = (new ReportKeyedSum(reader: $this->reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => self::LOOKUP]
		);

		$this->assertEqualsWithDelta(['P1' => 190.25, 'P2' => 150.25], $sums, 0.0001);
	}

	public function testReadsTheOtherSchemaOnceWithItsOwnFilter(): void {
		$this->rows['mapping'] = [
			['glAccountNumber' => '4000', 'allocationPercentage' => 100, 'programmeCode' => 'P1'],
			['glAccountNumber' => '4100', 'allocationPercentage' => 100, 'programmeCode' => 'P1'],
		];
		$lookup = (self::LOOKUP + ['filters' => ['administration' => 'a-1']]);

		(new ReportKeyedSum(reader: $this->reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => ['status' => 'active'], 'groupBy' => 'programmeCode', 'lookup' => $lookup]
		);

		$this->assertSame(
			[
				['schema' => 'ledger-line', 'filter' => ['administration' => 'a-1'], 'fields' => ['accountNumber', 'amount']],
				['schema' => 'mapping', 'filter' => ['status' => 'active'], 'fields' => ['glAccountNumber', 'allocationPercentage', 'programmeCode']],
			],
			$this->reads
		);
	}

	public function testAKeyThatMatchesNothingAddsZero(): void {
		$this->rows['mapping'] = [
			['glAccountNumber' => '7777', 'allocationPercentage' => 100, 'programmeCode' => 'P3'],
		];
		$this->rows['ledger-line'] = [
			['accountNumber' => '4000', 'amount' => 200],
		];

		$sums = (new ReportKeyedSum(reader: $this->reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => self::LOOKUP]
		);

		$this->assertSame(['P3' => 0.0], $sums);
	}

	public function testACountedObjectWithoutAKeyAddsNothing(): void {
		$this->rows['mapping'] = [
			['allocationPercentage' => 100, 'programmeCode' => 'P1'],
			['glAccountNumber' => '', 'allocationPercentage' => 100, 'programmeCode' => 'P1'],
			['glAccountNumber' => '4000', 'allocationPercentage' => 100, 'programmeCode' => 'P2'],
		];
		$this->rows['ledger-line'] = [
			['accountNumber' => '', 'amount' => 500],
			['amount' => 300],
			['accountNumber' => '4000', 'amount' => 20],
		];

		$sums = (new ReportKeyedSum(reader: $this->reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => self::LOOKUP]
		);

		$this->assertSame(['P1' => 0.0, 'P2' => 20.0], $sums);
	}

	public function testANonTextWeightIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('weight');

		ReportKeyedSum::lookup(call: ['lookup' => (['weight' => 100] + self::LOOKUP)]);
	}

	public function testANonTextRegisterIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('register');

		ReportKeyedSum::lookup(call: ['lookup' => (self::LOOKUP + ['register' => 7])]);
	}

	public function testOnlyTheLinesTheReaderReturnsAreSummed(): void {
		// The reader answers with the caller's rights: a line the caller may not read is never in its rows.
		$this->rows['mapping'] = [
			['glAccountNumber' => '4000', 'programmeCode' => 'P1'],
		];
		$this->rows['ledger-line'] = [
			['accountNumber' => '4000', 'amount' => 30],
			['accountNumber' => '4000', 'amount' => 'not a number'],
			['accountNumber' => null, 'amount' => 500],
		];
		$lookup = self::LOOKUP;
		unset($lookup['weight'], $lookup['divisor']);

		$sums = (new ReportKeyedSum(reader: $this->reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => $lookup]
		);

		$this->assertSame(['P1' => 30.0], $sums);
	}

	public function testAnUnreadablePropertyRefusesTheMetric(): void {
		$reader = $this->createMock(ReportRowReader::class);
		$reader->method('pair')->willReturn([new Register(), new Schema()]);
		$reader->method('rows')->willThrowException(new NotAuthorizedException('amount may not be read'));

		$this->expectException(NotAuthorizedException::class);
		(new ReportKeyedSum(reader: $reader))->sumByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => self::LOOKUP]
		);
	}

	public function testWeightIsOneWithoutAWeightFieldAndZeroForAMissingWeight(): void {
		$this->assertSame(1.0, ReportKeyedSum::weight(row: [], lookup: ['divisor' => 100]));
		$this->assertSame(0.0, ReportKeyedSum::weight(row: [], lookup: self::LOOKUP));
		$this->assertSame(0.25, ReportKeyedSum::weight(row: ['allocationPercentage' => '25'], lookup: self::LOOKUP));
	}

	public function testTheObjectMetricsAnswerALookupThroughTheKeyedSum(): void {
		$this->rows['mapping']     = [['glAccountNumber' => '4000', 'allocationPercentage' => 100, 'programmeCode' => 'P1']];
		$this->rows['ledger-line'] = [['accountNumber' => '4000', 'amount' => 12]];
		$metrics = new ReportObjectMetrics(
			dates: $this->createMock(ReportDateDifference::class),
			products: $this->createMock(ReportFieldProduct::class),
			keyedSums: new ReportKeyedSum(reader: $this->reader)
		);

		$sums = $metrics->keyedByGroup(
			source: $this->source(),
			call: ['filter' => [], 'groupBy' => 'programmeCode', 'lookup' => self::LOOKUP]
		);

		$this->assertSame(['P1' => 12.0], $sums);
	}

	public function testTheObjectMetricsRefuseALookupWithoutAKeyedSum(): void {
		$metrics = new ReportObjectMetrics(
			dates: $this->createMock(ReportDateDifference::class),
			products: $this->createMock(ReportFieldProduct::class)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('LOOKUP is not available here');
		$metrics->keyedByGroup(source: $this->source(), call: ['lookup' => self::LOOKUP]);
	}

	public function testAnUngroupedLookupIsRefusedWithTheReason(): void {
		$metrics = new ReportObjectMetrics(
			dates: $this->createMock(ReportDateDifference::class),
			products: $this->createMock(ReportFieldProduct::class),
			keyedSums: new ReportKeyedSum(reader: $this->reader)
		);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('LOOKUP sums per group; use it in a section with groupBy');
		$metrics->answer(source: $this->source(), call: ['metric' => 'lookup', 'filter' => [], 'args' => ['lookup' => 'spend']]);
	}

	public function testAnIncompleteLookupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A lookup metric needs foreignKey, field');
		ReportKeyedSum::lookup(call: ['lookup' => ['schema' => 'ledger-line', 'key' => 'glAccountNumber']]);
	}

	public function testAMissingLookupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		ReportKeyedSum::lookup(call: []);
	}

	public function testANonPositiveDivisorIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The divisor of a lookup metric must be a positive number');
		ReportKeyedSum::lookup(call: ['lookup' => (['divisor' => 0] + self::LOOKUP)]);
	}
}//end class
