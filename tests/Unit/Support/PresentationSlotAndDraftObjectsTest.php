<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: PresentationCheck (declared,
 * schemaRef, registerRef), AggregationSlot::fromAdhocQuery (a stable name per
 * query shape), PatternSetVersion::basePatternSet, BookmarkDraft (copies on
 * withDetails and ownedBy) and RecomputeResult::fromRun.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Command\RematerialiseRun;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\NlPatternSet;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot;
use OCA\OpenRegister\Search\Service\PresentationCheck;
use OCA\OpenRegister\Service\BookmarkDraft;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\PresentationCheck::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion::class)]
#[CoversClass(\OCA\OpenRegister\Service\BookmarkDraft::class)]
#[CoversClass(\OCA\OpenRegister\Service\Calculation\RecomputeResult::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class PresentationSlotAndDraftObjectsTest extends TestCase {

	public function testPresentationCheckReadsDeclaredPathsAndFirstRefs(): void {
		$check = new PresentationCheck(
			presentation: ['map' => ['lat' => 'latitude', 'lng' => 'longitude.deep']],
			query: ['schemas' => ['meldingen', 'other'], 'registers' => [7]]
		);

		$this->assertSame('latitude', $check->declared('map.lat'));
		$this->assertSame('longitude.deep', $check->declared('map.lng'));
		$this->assertNull($check->declared('map.zoom'));
		$this->assertNull($check->declared('card.title'));
		$this->assertSame('meldingen', $check->schemaRef());
		$this->assertSame(7, $check->registerRef());

		$empty = new PresentationCheck(presentation: [], query: []);
		$this->assertNull($empty->schemaRef());
		$this->assertNull($empty->registerRef());
	}//end testPresentationCheckReadsDeclaredPathsAndFirstRefs()

	public function testFromAdhocQueryNamesBySha1OfTheQueryShape(): void {
		$query = AggregationQuery::grouped('count', null, ['status' => 'open']);
		$table = new RegisterSchemaRef(register: 3, schema: 'melding');

		$slot = AggregationSlot::fromAdhocQuery($table, $query);

		$this->assertSame('3', $slot->registerSlug);
		$this->assertSame('melding', $slot->schemaSlug);
		$this->assertSame('adhoc:' . sha1(json_encode($query->toArray())), $slot->name);
		$this->assertSame(['status' => 'open'], $slot->filter);

		$same  = AggregationSlot::fromAdhocQuery($table, AggregationQuery::grouped('count', null, ['status' => 'open']));
		$other = AggregationSlot::fromAdhocQuery($table, AggregationQuery::grouped('count', null, ['status' => 'closed']));
		$this->assertSame($slot->name, $same->name);
		$this->assertNotSame($slot->name, $other->name);
	}//end testFromAdhocQueryNamesBySha1OfTheQueryShape()

	public function testBasePatternSetNamesTheShippedSet(): void {
		$version = new PatternSetVersion();

		$this->assertSame(
			[
				'name'        => 'NlPatternSet',
				'version'     => NlPatternSet::VERSION,
				'changedAt'   => NlPatternSet::CHANGED_AT,
				'entityTypes' => [
					EntityRecognitionHandler::ENTITY_TYPE_SSN,
					EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE,
				],
			],
			$version->basePatternSet()
		);
		$this->assertSame(NlPatternSet::VERSION, $version->patternsVersion());
		$this->assertSame(NlPatternSet::CHANGED_AT, $version->patternsChangedAt());
	}//end testBasePatternSetNamesTheShippedSet()

	public function testBookmarkDraftCopiesOnEveryChange(): void {
		$draft = new BookmarkDraft(title: 'Docs', url: 'https://docs.example.org');

		$detailed = $draft->withDetails('Handleiding', ['help']);
		$owned    = $detailed->ownedBy('anna');

		$this->assertNull($draft->description());
		$this->assertSame([], $draft->tags());
		$this->assertSame('', $draft->ownerId());
		$this->assertSame('Handleiding', $detailed->description());
		$this->assertSame(['help'], $detailed->tags());
		$this->assertSame('', $detailed->ownerId());
		$this->assertSame('anna', $owned->ownerId());
		$this->assertSame('Handleiding', $owned->description());
		$this->assertSame('Docs', $owned->title);
	}//end testBookmarkDraftCopiesOnEveryChange()

	public function testRecomputeResultFromRun(): void {
		$run = (new ReflectionClass(RematerialiseRun::class))->newInstanceWithoutConstructor();
		$run->touched   = 4;
		$run->unchanged = 2;
		$run->failures  = [['id' => 'u-1', 'reason' => RecomputeResult::REASON_SAVE]];

		$result = RecomputeResult::fromRun($run);

		$this->assertSame(
			['touched' => 4, 'unchanged' => 2, 'failed' => [['id' => 'u-1', 'reason' => 'save']]],
			$result->toArray()
		);
	}//end testRecomputeResultFromRun()
}//end class
