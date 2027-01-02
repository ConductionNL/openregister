<?php

/**
 * The small private tails of AggregationRunner that no end-to-end case reaches.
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
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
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
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRun;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Each case calls one private helper of AggregationRunner via reflection and
 * pins its edge: skipped group fields, unparsable date-looking strings, the
 * empty reducer, boolean spellings, the MySQL bucket expressions per gap,
 * date binding, and the two guard exceptions of joins and cross-schema runs.
 */
#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationRunner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationPresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\MetricExpressionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class AggregationRunnerPrivateTailsTest extends TestCase {

	public function testGroupFieldsSkipEmptyNonStringAndRepeatedEntries(): void {
		$fields = $this->call('resolveGroupFields', ['status', '', 7, 'status', null, 'team', 'team']);

		$this->assertSame(['status', 'team'], $fields);
	}//end testGroupFieldsSkipEmptyNonStringAndRepeatedEntries()

	public function testDateStampIsNullForADateShapedStringThatDoesNotParse(): void {
		$this->assertNull($this->call('dateStamp', '2026-13-45'));
		$this->assertSame(0.0, $this->call('dateStamp', '1970-01-01'));
	}//end testDateStampIsNullForADateShapedStringThatDoesNotParse()

	public function testReduceFromFirstIsNullWithoutValues(): void {
		$this->assertNull($this->call('reduceFromFirst', [], static fn (float $a, float $b): float => ($a + $b)));
		$this->assertSame(6.0, $this->call('reduceFromFirst', [1.0, 2.0, 3.0], static fn (float $a, float $b): float => ($a + $b)));
	}//end testReduceFromFirstIsNullWithoutValues()

	public function testAsBooleanReadsSpellingsAndNullsTheRest(): void {
		$this->assertTrue($this->call('asBoolean', 'yes'));
		$this->assertFalse($this->call('asBoolean', 'off'));
		$this->assertTrue($this->call('asBoolean', 1));
		$this->assertNull($this->call('asBoolean', 'maybe'));
		$this->assertFalse($this->call('asBoolean', false));
	}//end testAsBooleanReadsSpellingsAndNullsTheRest()

	public function testNormaliseForCompareTurnsDatesIntoTimestamps(): void {
		$date = new DateTimeImmutable('2026-01-02T03:04:05', new DateTimeZone('UTC'));

		$this->assertSame($date->getTimestamp(), $this->call('normaliseForCompare', $date));
		$this->assertSame('2026-99-99T99:99', $this->call('normaliseForCompare', '2026-99-99T99:99'));
		$this->assertSame('plain', $this->call('normaliseForCompare', 'plain'));
	}//end testNormaliseForCompareTurnsDatesIntoTimestamps()

	public function testMysqlBucketExpressionPerGap(): void {
		$this->assertSame(
			'DATE_FORMAT(`d` - INTERVAL ((DAYOFWEEK(`d`) + 5) MOD 7) DAY, \'%Y-%m-%dT00:00:00Z\')',
			$this->call('mysqlBucketExpression', '`d`', 'week')
		);
		$this->assertSame(
			'CONCAT(YEAR(`d`), \'-\', LPAD(((QUARTER(`d`) - 1) * 3 + 1), 2, \'0\'), \'-01T00:00:00Z\')',
			$this->call('mysqlBucketExpression', '`d`', 'quarter')
		);
		$this->assertSame('DATE_FORMAT(`d`, \'%Y-%m-01T00:00:00Z\')', $this->call('mysqlBucketExpression', '`d`', 'month'));
		$this->assertSame('DATE_FORMAT(`d`, \'%Y-01-01T00:00:00Z\')', $this->call('mysqlBucketExpression', '`d`', 'year'));
		$this->assertSame('DATE_FORMAT(`d`, \'%Y-%m-%dT00:00:00Z\')', $this->call('mysqlBucketExpression', '`d`', 'fortnight'));
		$this->assertSame('DATE_FORMAT(`d`, \'%Y-%m-%dT%H:00:00Z\')', $this->call('mysqlBucketExpression', '`d`', 'hour'));
	}//end testMysqlBucketExpressionPerGap()

	public function testBindValueFormatsADateAsAtom(): void {
		$date = new DateTimeImmutable('2026-05-01T10:30:15', new DateTimeZone('+02:00'));

		$this->assertSame('2026-05-01T10:30:15+02:00', $this->call('bindValue', $date));
	}//end testBindValueFormatsADateAsAtom()

	public function testJoinRefusesAnEnvelopeWithoutGroups(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Aggregation join expected a grouped result to attach to.');

		$this->call('assertJoinable', ['value' => 3], ['status']);
	}//end testJoinRefusesAnEnvelopeWithoutGroups()

	public function testJoinRefusesAScalarGroupsValue(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Aggregation join expected a grouped result to attach to.');

		$this->call('assertJoinable', ['groups' => 'nope'], ['status']);
	}//end testJoinRefusesAScalarGroupsValue()

	public function testCrossTargetRefusesAnEmptyFrom(): void {
		$run       = new NamedAggregationRun(register: $this->createMock(Register::class), schema: $this->createMock(Schema::class), name: 'n');
		$run->spec = ['from' => '', 'metric' => 'count'];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cross-schema aggregation spec is missing a non-empty `from` key.');

		$this->call('resolveCrossTarget', $run, []);
	}//end testCrossTargetRefusesAnEmptyFrom()

	/**
	 * Invoke a private method of a fresh runner.
	 *
	 * @param string $method The method name.
	 * @param mixed  ...$args Its positional arguments.
	 *
	 * @return mixed
	 */
	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(AggregationRunner::class, $method))->invoke($this->runner(), ...$args);
	}//end call()

	/**
	 * A runner with inert collaborators.
	 *
	 * @return AggregationRunner
	 */
	private function runner(): AggregationRunner {
		$session = $this->createMock(IUserSession::class);
		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapper::class)),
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
