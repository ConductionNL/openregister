<?php

/**
 * Min and max over a date property answer the date, not null.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\Aggregation\RowAggregation;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A supplier's 'last delivery' is max over a date-time property: the PHP path
 * compares dates as dates and the native SQL (which casts to a number) is not
 * used for min/max over a string property.
 */
class AggregationRunnerDateExtremumTest extends TestCase {

	private const DELIVERIES = [
		['supplier' => 'a', 'deliveredAt' => '2026-11-03T09:00:00+01:00', 'amount' => 3],
		['supplier' => 'a', 'deliveredAt' => '2026-11-27T10:00:00+01:00', 'amount' => '12.5'],
		['supplier' => 'a', 'deliveredAt' => '2026-02-14', 'amount' => 7],
		['supplier' => 'a', 'deliveredAt' => null, 'amount' => null],
		['supplier' => 'a', 'deliveredAt' => '', 'amount' => ''],
		['supplier' => 'a', 'deliveredAt' => 'soon', 'amount' => 'x'],
	];

	public function testMaxOfADateColumnIsTheLatestDateAsStored(): void {
		self::assertSame('2026-11-27T10:00:00+01:00', $this->metric(metric: 'max', field: 'deliveredAt', rows: self::DELIVERIES));
	}

	public function testMinOfADateColumnIsTheEarliestDateAsStored(): void {
		self::assertSame('2026-02-14', $this->metric(metric: 'min', field: 'deliveredAt', rows: self::DELIVERIES));
	}

	public function testDatesCompareAsPointsInTimeNotAsText(): void {
		$rows = [
			['at' => '2026-11-27T23:30:00-02:00'],
			['at' => '2026-11-28T00:30:00Z'],
		];

		// 23:30 at -02:00 is 01:30Z on the 28th: later, although it sorts first as text.
		self::assertSame('2026-11-27T23:30:00-02:00', $this->metric(metric: 'max', field: 'at', rows: $rows));
	}

	public function testDateTimeObjectsAnswerAnIsoString(): void {
		$rows = [
			['at' => new DateTimeImmutable('2026-01-02T03:04:05+00:00')],
			['at' => new DateTimeImmutable('2025-01-02T03:04:05+00:00')],
		];

		self::assertSame('2026-01-02T03:04:05+00:00', $this->metric(metric: 'max', field: 'at', rows: $rows));
	}

	public function testNumericColumnsStillAnswerNumbers(): void {
		self::assertSame(12.5, $this->metric(metric: 'max', field: 'amount', rows: self::DELIVERIES));
		self::assertSame(3.0, $this->metric(metric: 'min', field: 'amount', rows: self::DELIVERIES));
	}

	public function testAColumnWithoutNumbersOrDatesAnswersNull(): void {
		$rows = [['note' => 'soon'], ['note' => ''], ['note' => null], []];

		self::assertNull($this->metric(metric: 'max', field: 'note', rows: $rows));
		self::assertNull($this->metric(metric: 'min', field: 'note', rows: []));
	}

	public function testNativeSqlIsNotUsedForMinOrMaxOverAStringProperty(): void {
		$schema = new Schema();
		$schema->setProperties([
			'deliveredAt' => ['type' => 'string', 'format' => 'date-time'],
			'amount'      => ['type' => 'number'],
		]);

		self::assertFalse($this->fits(metric: 'max', field: 'deliveredAt', schema: $schema));
		self::assertFalse($this->fits(metric: 'min', field: 'deliveredAt', schema: $schema));
		self::assertTrue($this->fits(metric: 'max', field: 'amount', schema: $schema));
		self::assertTrue($this->fits(metric: 'sum', field: 'deliveredAt', schema: $schema));
		self::assertTrue($this->fits(metric: 'count', field: null, schema: $schema));
		self::assertTrue($this->fits(metric: 'max', field: 'undeclared', schema: $schema));
	}

	/**
	 * Run computeMetric() over rows.
	 *
	 * @param string                           $metric The metric.
	 * @param string                           $field  The field.
	 * @param array<int, array<string, mixed>> $rows   The rows.
	 *
	 * @return mixed
	 */
	private function metric(string $metric, string $field, array $rows): mixed {
		$method = new ReflectionMethod(AggregationRunner::class, 'computeMetric');
		return $method->invoke($this->runner(), $rows, new RowAggregation(metric: $metric, field: $field));
	}

	private function fits(string $metric, ?string $field, Schema $schema): bool {
		$method = new ReflectionMethod(AggregationRunner::class, 'nativeMetricFitsField');
		return $method->invoke(null, ['metric' => $metric, 'field' => $field], $schema);
	}

	private function runner(): AggregationRunner {
		$session = $this->createMock(IUserSession::class);
		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
						registers: $this->createMock(RegisterMapper::class),
						schemas: $this->createMock(SchemaMapper::class),
						tables: $this->createMock(MagicMapper::class)
					),
					db: $this->createMock(IDBConnection::class)
				),
				cache: $this->createMock(AggregationCache::class)
			),
			access: new AggregationAccess(
				permissionHandler: $this->createMock(PermissionHandler::class),
				organizationHandler: $this->createMock(MagicOrganizationHandler::class)
			),
			caller: new AggregationCaller(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class),
				placeholders: new PlaceholderResolver($session)
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->createMock(TranslationHandler::class),
				languageService: $this->createMock(LanguageService::class)
			)
		);
	}//end runner()
}//end class
