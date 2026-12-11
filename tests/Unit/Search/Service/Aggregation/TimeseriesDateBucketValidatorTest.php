<?php

/**
 * A timeseries request's date bucket: its interval, the field's format for sub-day intervals, and the range.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesDateBucketValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for TimeseriesDateBucketValidator.
 */
class TimeseriesDateBucketValidatorTest extends TestCase {

	/**
	 * A request without an interval has no date bucket.
	 *
	 * @return void
	 */
	public function testNoIntervalMeansNoBucket(): void {
		$validator = new TimeseriesDateBucketValidator();

		$this->assertNull($validator->validate(input: ['field' => 'datum'], schema: $this->schema()));
		$this->assertNull($validator->validate(input: ['interval' => ''], schema: $this->schema()));
	}//end testNoIntervalMeansNoBucket()

	/**
	 * Every interval, in any case, maps to its gap.
	 *
	 * @param string $interval The requested interval.
	 * @param string $gap      The expected gap.
	 *
	 * @return void
	 */
	#[DataProvider('intervals')]
	public function testTheIntervalMapsToItsGap(string $interval, string $gap): void {
		$bucket = (new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => $interval, 'field' => 'tijdstip', 'from' => '2026-01-01', 'to' => '2026-12-31'],
			schema: $this->schema()
		);

		$this->assertSame(['field' => 'tijdstip', 'start' => '2026-01-01', 'end' => '2026-12-31', 'gap' => $gap], $bucket);
	}//end testTheIntervalMapsToItsGap()

	/**
	 * The intervals and their gaps.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function intervals(): array {
		return [
			'minute' => ['MINUTE', 'minute'],
			'hour' => ['hour', 'hour'],
			'day' => ['DAY', 'day'],
			'week' => ['Week', 'week'],
			'month' => ['MONTH', 'month'],
			'quarter' => ['quarter', 'quarter'],
			'year' => ['YEAR', 'year'],
		];
	}//end intervals()

	/**
	 * An unknown interval is refused, listing the known ones.
	 *
	 * @return void
	 */
	public function testAnUnknownIntervalIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`interval` MUST be one of MINUTE, HOUR, DAY, WEEK, MONTH, QUARTER, YEAR (got: decade)');

		(new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => 'decade', 'from' => '2026-01-01', 'to' => '2026-12-31'],
			schema: $this->schema()
		);
	}//end testAnUnknownIntervalIsRefused()

	/**
	 * A sub-day interval on a date-only field is refused, naming the field and its format.
	 *
	 * @return void
	 */
	public function testASubDayIntervalOnADateFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('sub-day interval "HOUR" requires a `date-time` field; "datum" has format "date"');

		(new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => 'hour', 'field' => 'datum', 'from' => '2026-01-01', 'to' => '2026-01-02'],
			schema: $this->schema()
		);
	}//end testASubDayIntervalOnADateFieldIsRefused()

	/**
	 * A sub-day interval on a field without a format is refused as unspecified.
	 *
	 * @return void
	 */
	public function testASubDayIntervalOnAnUnformattedFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"naam" has format "unspecified"');

		(new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => 'MINUTE', 'field' => 'naam', 'from' => '2026-01-01', 'to' => '2026-01-02'],
			schema: $this->schema()
		);
	}//end testASubDayIntervalOnAnUnformattedFieldIsRefused()

	/**
	 * A sub-day interval on a field the schema does not declare is refused as unspecified.
	 *
	 * @return void
	 */
	public function testASubDayIntervalOnAnUndeclaredFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('sub-day interval "HOUR" requires a `date-time` field; "onbekend" has format "unspecified"');

		(new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => 'hour', 'field' => 'onbekend', 'from' => '2026-01-01', 'to' => '2026-01-02'],
			schema: $this->schema()
		);
	}//end testASubDayIntervalOnAnUndeclaredFieldIsRefused()

	/**
	 * A sub-day interval is allowed on a date-time property and on the metadata timestamps.
	 *
	 * @return void
	 */
	public function testASubDayIntervalIsAllowedOnDateTimeFields(): void {
		$validator = new TimeseriesDateBucketValidator();

		foreach (['tijdstip', '_created', '_updated', '_deleted_at'] as $field) {
			$bucket = $validator->validate(
				input: ['interval' => 'HOUR', 'field' => $field, 'from' => '2026-01-01T00:00:00Z', 'to' => '2026-01-01T12:00:00Z'],
				schema: $this->schema()
			);
			$this->assertSame('hour', $bucket['gap'], $field);
		}

		$day = $validator->validate(input: ['interval' => 'DAY', 'field' => 'naam', 'from' => '2026-01-01', 'to' => '2026-01-02'], schema: $this->schema());
		$this->assertSame('day', $day['gap']);
	}//end testASubDayIntervalIsAllowedOnDateTimeFields()

	/**
	 * A missing bound is refused.
	 *
	 * @return void
	 */
	public function testAMissingBoundIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`from` and `to` are required when `interval` is set');

		(new TimeseriesDateBucketValidator())->validate(input: ['interval' => 'DAY', 'field' => 'datum', 'from' => '2026-01-01'], schema: $this->schema());
	}//end testAMissingBoundIsRefused()

	/**
	 * An unparseable bound is refused.
	 *
	 * @return void
	 */
	public function testAnUnparseableBoundIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`from` and `to` MUST be parseable ISO-8601 datetimes');

		(new TimeseriesDateBucketValidator())->validate(
			input: ['interval' => 'DAY', 'field' => 'datum', 'from' => '2026-01-01', 'to' => 'gisteren of zo'],
			schema: $this->schema()
		);
	}//end testAnUnparseableBoundIsRefused()

	/**
	 * A real schema with a date, a date-time and an unformatted property.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'datum' => ['type' => 'string', 'format' => 'date'],
				'tijdstip' => ['type' => 'string', 'format' => 'date-time'],
				'naam' => ['type' => 'string'],
			]
		);

		return $schema;
	}//end schema()
}//end class
