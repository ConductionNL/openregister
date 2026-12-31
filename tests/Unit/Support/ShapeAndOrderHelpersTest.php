<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for static helpers no test called by name:
 * AggregationQueryShape::canonicaliseFilter / normaliseMetricEntry,
 * PromotionService::requireOtapOrder (forward only, an unset environment reads
 * as production, the same organisation never promotes to itself),
 * CascadeItem::hasOnlyEmptyId, CalendarFeedTokenService::storedForm,
 * RedactionVerdictStore::publicForm (published only when clean AND allowed)
 * and ReportRowFields::metadataColumn.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\PromotionRefusedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeItem;
use OCA\OpenRegister\Service\Organisation\PromotionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\Organisation\PromotionService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeItem::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calendar\CalendarFeedTokenService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PromotionRefusedException::class)]
final class ShapeAndOrderHelpersTest extends TestCase {

	public function testCanonicaliseFilterSortsKeysOneLevelDeep(): void {
		$filter = [
			'status' => ['b' => 2, 'a' => 1],
			'@self' => ['schema' => 's', 'register' => 'r', 'nested' => ['z' => 1, 'y' => 2]],
			'name' => 'x',
		];

		$result = AggregationQueryShape::canonicaliseFilter($filter);

		$this->assertSame(['@self', 'name', 'status'], array_keys($result));
		$this->assertSame(['a' => 1, 'b' => 2], $result['status']);
		$this->assertSame(['nested', 'register', 'schema'], array_keys($result['@self']));
		$this->assertSame(['z' => 1, 'y' => 2], $result['@self']['nested']);
		$this->assertSame(
			AggregationQueryShape::canonicaliseFilter(['b' => ['y' => 1, 'x' => 2], 'a' => 1]),
			AggregationQueryShape::canonicaliseFilter(['a' => 1, 'b' => ['x' => 2, 'y' => 1]])
		);
	}

	public function testNormaliseMetricEntryKeepsOnlyMeaningfulParts(): void {
		$this->assertSame(['metric' => 'count', 'field' => null], AggregationQueryShape::normaliseMetricEntry(['metric' => 'count']));
		$this->assertSame(
			['metric' => 'count', 'field' => null],
			AggregationQueryShape::normaliseMetricEntry(['metric' => 'count', 'field' => '', 'condition' => [], 'as' => ''])
		);
		$this->assertSame(
			['metric' => 'sum', 'field' => 'amount', 'condition' => ['status' => 'open'], 'as' => 'openTotal'],
			AggregationQueryShape::normaliseMetricEntry(
				['as' => 'openTotal', 'condition' => ['status' => 'open'], 'field' => 'amount', 'metric' => 'sum', 'extra' => 1]
			)
		);
		$this->assertSame(
			['metric' => 'avg', 'field' => 'n'],
			AggregationQueryShape::normaliseMetricEntry(['metric' => 'avg', 'field' => 'n', 'condition' => 'status=open', 'as' => 7])
		);
	}

	private function organisation(string $uuid, ?string $environment): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setEnvironment($environment);
		return $organisation;
	}

	public function testPromotionForwardAlongOtapPasses(): void {
		$pairs = [
			['development', 'test'], ['development', 'production'], ['test', 'acceptance'],
			['acceptance', 'production'], ['test', null], ['development', ''],
		];
		foreach ($pairs as [$from, $to]) {
			PromotionService::requireOtapOrder($this->organisation('a', $from), $this->organisation('b', $to));
			$this->addToAssertionCount(1);
		}
	}

	public function testPromotionBackwardSidewaysOrUnknownIsRefused(): void {
		$pairs = [
			['a', 'test', 'b', 'development'],
			['a', 'production', 'b', 'acceptance'],
			['a', 'test', 'b', 'test'],
			['a', null, 'b', 'production'],
			['a', 'staging', 'b', 'production'],
			['a', 'development', 'b', 'staging'],
			['a', 'development', 'a', 'test'],
		];
		foreach ($pairs as [$sourceUuid, $from, $targetUuid, $to]) {
			try {
				PromotionService::requireOtapOrder($this->organisation($sourceUuid, $from), $this->organisation($targetUuid, $to));
				$this->fail(var_export([$from, $to], true).' should be refused');
			} catch (PromotionRefusedException $e) {
				$this->assertSame('invalid', $e->reason);
				$this->assertSame(400, $e->statusCode);
				$this->assertSame(PromotionService::ORDER_MESSAGE, $e->getMessage());
			}
		}
	}

	public function testARefusalNamesBothSidesWithTheirEffectiveEnvironment(): void {
		try {
			PromotionService::requireOtapOrder($this->organisation('src', null), $this->organisation('dst', 'test'));
			$this->fail('production to test should be refused');
		} catch (PromotionRefusedException $e) {
			$this->assertSame(
				[[
					'source' => ['uuid' => 'src', 'environment' => 'production'],
					'target' => ['uuid' => 'dst', 'environment' => 'test'],
				]],
				$e->refusals
			);
		}
	}

	public function testHasOnlyEmptyId(): void {
		$this->assertTrue(CascadeItem::hasOnlyEmptyId(['id' => '']));
		$this->assertTrue(CascadeItem::hasOnlyEmptyId(['id' => 0]));
		$this->assertTrue(CascadeItem::hasOnlyEmptyId(['id' => []]));
		$this->assertFalse(CascadeItem::hasOnlyEmptyId(['id' => null]));
		$this->assertFalse(CascadeItem::hasOnlyEmptyId(['id' => 'abc']));
		$this->assertFalse(CascadeItem::hasOnlyEmptyId(['id' => '', 'name' => 'x']));
		$this->assertFalse(CascadeItem::hasOnlyEmptyId(['uuid' => '']));
		$this->assertFalse(CascadeItem::hasOnlyEmptyId([]));
	}

	public function testStoredFormIsTheSha256OfTheToken(): void {
		$this->assertSame(hash('sha256', 'feed-token'), CalendarFeedTokenService::storedForm('feed-token'));
		$this->assertSame(64, strlen(CalendarFeedTokenService::storedForm('')));
		$this->assertNotSame(CalendarFeedTokenService::storedForm('a'), CalendarFeedTokenService::storedForm('A'));
	}

	public function testPublicFormOfACleanAllowedVerdict(): void {
		$this->assertSame(
			[
				'verdict' => 'clean',
				'mayBePublished' => true,
				'outputMode' => 'pdf',
				'routesChecked' => ['text', '12'],
				'findings' => [['route' => 'text', 'count' => 0], ['route' => '', 'count' => 3]],
			],
			RedactionVerdictStore::publicForm([
				'verdict' => 'clean',
				'mayBePublished' => true,
				'outputMode' => 'pdf',
				'routesChecked' => ['first' => 'text', 'second' => 12],
				'findings' => [['route' => 'text', 'count' => '0', 'secret' => 'x'], 'not a finding', ['count' => 3]],
				'internal' => 'dropped',
			])
		);
	}

	public function testPublicFormNeverPublishesUnlessCleanAndAllowed(): void {
		$this->assertFalse(RedactionVerdictStore::publicForm(['verdict' => 'leaky', 'mayBePublished' => true])['mayBePublished']);
		$this->assertFalse(RedactionVerdictStore::publicForm(['verdict' => 'clean', 'mayBePublished' => 'yes'])['mayBePublished']);
		$this->assertFalse(RedactionVerdictStore::publicForm(['verdict' => 'clean'])['mayBePublished']);

		$this->assertSame(
			['verdict' => 'unverifiable', 'mayBePublished' => false, 'outputMode' => '', 'routesChecked' => [], 'findings' => []],
			RedactionVerdictStore::publicForm([])
		);
	}

	public function testMetadataColumn(): void {
		$cases = [
			'@self.created' => 'created', '@self.anything' => 'anything', '@self.' => '',
			'_created' => 'created', '_updated' => 'updated', '_owner' => 'owner', '_organisation' => 'organisation',
			'_uuid' => 'uuid', '_name' => 'name', '_schema' => null, '_' => null, 'created' => null,
			'self.created' => null, '@selfcreated' => null, '' => null,
		];
		foreach ($cases as $name => $expected) {
			$this->assertSame($expected, ReportRowFields::metadataColumn($name), $name);
		}
	}
}
