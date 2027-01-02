<?php

/**
 * Characterisation tests for AggregationRunner's scalar-value, row-filter and mean helpers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Pins scalarAggValue(), rowMatchesFilter(), avg(), mysqlBucketFormat()
 * assertJoinParentGrouped() and the native group merge, helpers that AggregationRunner's larger
 * units were split into.
 */
class AggregationRunnerScalarAndRowFilterTest extends TestCase {

	private function runner(): AggregationRunner {
		$session = $this->createMock(IUserSession::class);
		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapper::class)),
					db: $this->createMock(IDBConnection::class),
					dbalSourceProvider: null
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
				languageService: $this->createMock(LanguageService::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(AggregationRunner::class, $method))->invoke($this->runner(), ...$args);
	}

	public function testCountWithNoRowIsZero(): void {
		$this->assertSame(0, $this->call('scalarAggValue', 'count', null));
	}

	public function testCountFromStringIsAnInt(): void {
		$this->assertSame(7, $this->call('scalarAggValue', 'count', '7'));
	}

	public function testNumericStringOfOtherMetricIsAFloat(): void {
		$this->assertSame(2.5, $this->call('scalarAggValue', 'avg', '2.5'));
	}

	public function testNonStringValueIsKeptAsRead(): void {
		$this->assertNull($this->call('scalarAggValue', 'sum', null));
		$this->assertSame(4, $this->call('scalarAggValue', 'max', 4));
	}

	public function testRowMatchesWhenEveryCriterionHolds(): void {
		$row = ['status' => 'open', 'amount' => 10];
		$this->assertTrue($this->call('rowMatchesFilter', $row, ['status' => 'open', 'amount' => ['gte' => 5]]));
	}

	public function testRowFailsWhenOneCriterionFails(): void {
		$row = ['status' => 'open', 'amount' => 3];
		$this->assertFalse($this->call('rowMatchesFilter', $row, ['status' => 'open', 'amount' => ['gte' => 5]]));
	}

	public function testEmptyFilterMatchesEveryRow(): void {
		$this->assertTrue($this->call('rowMatchesFilter', ['a' => 1], []));
	}

	public function testApplyFilterKeepsMatchingRowsInOrder(): void {
		$rows = [['n' => 1], ['n' => 6], ['n' => 9], ['n' => 2]];
		$this->assertSame([['n' => 6], ['n' => 9]], $this->call('applyFilter', $rows, ['n' => ['gt' => 5]]));
	}

	public function testAvgSkipsNonNumericValues(): void {
		$rows = [['v' => 2], ['v' => 'x'], ['v' => '4'], []];
		$this->assertSame(3.0, $this->call('avg', $rows, 'v'));
	}

	public function testAvgOfNoNumericValuesIsNull(): void {
		$this->assertNull($this->call('avg', [['v' => null], ['v' => 'x']], 'v'));
	}

	public function testMysqlMonthBucketTruncatesToTheFirstDay(): void {
		$this->assertSame("DATE_FORMAT(`c`, '%Y-%m-01T00:00:00Z')", $this->call('mysqlBucketExpression', '`c`', 'month'));
	}

	public function testMysqlUnknownGapFallsBackToDay(): void {
		$this->assertSame('%Y-%m-%dT00:00:00Z', $this->call('mysqlBucketFormat', 'fortnight'));
	}

	public function testMysqlQuarterIsNotAPlainFormat(): void {
		$this->assertStringStartsWith('CONCAT(YEAR(`c`)', $this->call('mysqlBucketExpression', '`c`', 'quarter'));
	}

	public function testJoinOnAGroupedParentFieldMaps(): void {
		$this->assertSame(['org' => 'id'], $this->call('resolveJoinKeyMap', ['org' => 'id'], ['org']));
	}

	public function testJoinOnAnUngroupedParentFieldIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Aggregation join.on parent field "org" is not one of the groupBy fields.');
		$this->call('resolveJoinKeyMap', ['org' => 'id'], ['status']);
	}

	public function testNativeMetricGroupsMergeOnTheirSingleKey(): void {
		$perMetric = [
			['total', ['groups' => [['key' => 'a', 'value' => 3], ['value' => 1]]]],
			['open', ['groups' => [['key' => 'a', 'value' => 2]]]],
		];
		$this->assertSame(
			[['key' => 'a', 'values' => ['total' => 3, 'open' => 2]], ['key' => null, 'values' => ['total' => 1]]],
			$this->call('mergeNativeMetricGroups', $perMetric, false)
		);
	}

	public function testNativeMetricGroupsMergeOnTheirKeyTuple(): void {
		$perMetric = [
			['total', ['groups' => [['keys' => ['x' => 1, 'y' => 2], 'value' => 5], ['value' => 7]]]],
		];
		$this->assertSame(
			[['keys' => ['x' => 1, 'y' => 2], 'values' => ['total' => 5]], ['keys' => [], 'values' => ['total' => 7]]],
			$this->call('mergeNativeMetricGroups', $perMetric, true)
		);
	}
}
