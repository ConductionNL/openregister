<?php

/**
 * ReportRowFields: metadata and property names of a report row, and the filter in the object search's spelling.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportRowFields::class)]
final class ReportRowFieldsTest extends TestCase {
	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function columns(): array {
		return [
			'@self prefix, any name' => ['@self.anything', 'anything'],
			'underscore, known metadata' => ['_created', 'created'],
			'underscore, every metadata name' => ['_organisation', 'organisation'],
			'underscore, unknown name is a property' => ['_custom', null],
			'plain property' => ['status', null],
			'metadata name without underscore is a property' => ['created', null],
			'bare underscore' => ['_', null],
		];
	}

	#[DataProvider('columns')]
	public function testMetadataColumnNamesTheSelfColumnOrNull(string $name, ?string $expected): void {
		$this->assertSame($expected, ReportRowFields::metadataColumn($name));
	}

	public function testAMetadataFieldIsReadFromTheSelfBlock(): void {
		$row = ['created' => 'property wins not', '@self' => ['created' => '2026-01-02', 'owner' => 'alice']];

		$this->assertSame('2026-01-02', ReportRowFields::valueOf($row, '_created'));
		$this->assertSame('alice', ReportRowFields::valueOf($row, '@self.owner'));
	}

	public function testAPropertyIsReadFromTheRowItself(): void {
		$row = ['status' => 'open', '@self' => ['status' => 'not this']];

		$this->assertSame('open', ReportRowFields::valueOf($row, 'status'));
	}

	public function testAMissingFieldIsNull(): void {
		$this->assertNull(ReportRowFields::valueOf(['a' => 1], 'b'));
		$this->assertNull(ReportRowFields::valueOf(['a' => 1], '_created'));
		$this->assertNull(ReportRowFields::valueOf(['a' => 1, '@self' => []], '@self.owner'));
	}

	public function testAFalsyValueIsKeptAndNotTurnedIntoNull(): void {
		$this->assertSame(0, ReportRowFields::valueOf(['n' => 0], 'n'));
		$this->assertSame('', ReportRowFields::valueOf(['@self' => ['name' => '']], '_name'));
	}

	public function testSearchParamsMoveMetadataUnderSelfAndKeepProperties(): void {
		$params = ReportRowFields::searchParams([
			'status' => 'open',
			'_created' => ['gte' => '2026-01-01'],
			'@self.owner' => 'alice',
		]);

		$this->assertSame(
			['status' => 'open', '@self' => ['created' => ['gte' => '2026-01-01'], 'owner' => 'alice']],
			$params
		);
	}

	public function testAnExactValueIsUnwrappedFromEq(): void {
		$this->assertSame(
			['status' => 'open', '@self' => ['owner' => 'alice']],
			ReportRowFields::searchParams(['status' => ['eq' => 'open'], '_owner' => ['eq' => 'alice']])
		);
	}

	public function testAnEmptyFilterGivesNoParams(): void {
		$this->assertSame([], ReportRowFields::searchParams([]));
	}

	public function testARangeAndANumericMetadataValueAreKeptAsGiven(): void {
		$this->assertSame(
			['amount' => ['gte' => 10, 'lte' => 20], '@self' => ['schema' => 7]],
			ReportRowFields::searchParams(['amount' => ['gte' => 10, 'lte' => 20], '@self.schema' => 7])
		);
	}

	public function testAnExactValueTogetherWithARangeIsRefusedAndNamesTheField(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The filter on amount has an exact value and a range');

		ReportRowFields::searchParams(['amount' => ['eq' => 5, 'gte' => 1]]);
	}
}
