<?php

/**
 * The live-update hint a collection gets on a create or delete, the trigger
 * subject columns a flow lookup filters on, and the group-by shapes an
 * aggregation query accepts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Listener\CollectionHint;
use OCA\OpenRegister\Listener\RecentlyActiveUsers;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * CollectionHint, TriggerLookup::subjectColumns and AggregationQueryShape::groupByFields.
 */
#[CoversClass(\OCA\OpenRegister\Listener\CollectionHint::class)]
#[CoversClass(\OCA\OpenRegister\Db\Flow\TriggerLookup::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
class CollectionHintAndShapesTest extends TestCase {

	private function queue(): object {
		return new class {
			/**
			 * The pushes, in order: type and data.
			 *
			 * @var list<array{0: string, 1: array<string, mixed>}>
			 */
			public array $pushed = [];

			public function push(string $type, array $data): void {
				$this->pushed[] = [$type, $data];
			}
		};
	}//end queue()

	private function audience(array $userIds): RecentlyActiveUsers {
		$audience = $this->createMock(RecentlyActiveUsers::class);
		$audience->method('userIds')->willReturn($userIds);

		return $audience;
	}//end audience()

	private function payload(string $action, ?string $register='5', ?string $schema='9'): array {
		return ['action' => $action, 'register' => $register, 'schema' => $schema];
	}//end payload()

	public function testACreateOrDeleteGetsTheCollectionChannel(): void {
		$hint = new CollectionHint();

		$this->assertSame('or-5-9', $hint->channelFor('or', $this->payload('create')));
		$this->assertSame('or-5-9', $hint->channelFor('or', $this->payload('delete')));
	}//end testACreateOrDeleteGetsTheCollectionChannel()

	public function testAnUpdateHasNoCollectionChannel(): void {
		$this->assertNull((new CollectionHint())->channelFor('or', $this->payload('update')));
	}//end testAnUpdateHasNoCollectionChannel()

	public function testWithoutARegisterOrSchemaThereIsNoChannel(): void {
		$hint = new CollectionHint();

		$this->assertNull($hint->channelFor('or', $this->payload('create', null, '9')));
		$this->assertNull($hint->channelFor('or', $this->payload('create', '5', null)));
	}//end testWithoutARegisterOrSchemaThereIsNoChannel()

	public function testAnOpenCollectionHintGoesToEveryActiveUser(): void {
		$queue = $this->queue();
		$sent  = (new CollectionHint($this->audience(['anna', 'bert'])))
			->toOpenCollection($queue, true, 'or-5-9', ['action' => 'create', 'register' => '5', 'schema' => '9', 'uuid' => 'x']);

		$body = ['action' => 'create', 'register' => '5', 'schema' => '9'];
		$this->assertTrue($sent);
		$this->assertSame(
			[
				['notify_custom', ['user' => 'anna', 'message' => 'or-5-9', 'body' => $body]],
				['notify_custom', ['user' => 'bert', 'message' => 'or-5-9', 'body' => $body]],
			],
			$queue->pushed
		);
	}//end testAnOpenCollectionHintGoesToEveryActiveUser()

	public function testNoActiveUsersSendsNothingAndSaysSo(): void {
		$queue = $this->queue();

		$this->assertFalse((new CollectionHint($this->audience([])))->toOpenCollection($queue, true, 'or-5-9', $this->payload('create')));
		$this->assertSame([], $queue->pushed);
	}//end testNoActiveUsersSendsNothingAndSaysSo()

	public function testAClosedCollectionNoChannelOrNoAudienceSendsNothing(): void {
		$queue = $this->queue();

		$this->assertFalse((new CollectionHint($this->audience(['anna'])))->toOpenCollection($queue, false, 'or-5-9', $this->payload('create')));
		$this->assertFalse((new CollectionHint($this->audience(['anna'])))->toOpenCollection($queue, true, null, $this->payload('create')));
		$this->assertFalse((new CollectionHint())->toOpenCollection($queue, true, 'or-5-9', $this->payload('create')));
		$this->assertSame([], $queue->pushed);
	}//end testAClosedCollectionNoChannelOrNoAudienceSendsNothing()

	public function testFlushSendsOneBatchHintPerCollectionToEachUser(): void {
		$queue = $this->queue();
		(new CollectionHint($this->audience(['anna'])))->flush($queue, 'or', [['register' => '1', 'schema' => '2'], ['register' => '3', 'schema' => '4']]);

		$this->assertSame(
			[
				['notify_custom', ['user' => 'anna', 'message' => 'or-1-2', 'body' => ['action' => 'batch', 'register' => '1', 'schema' => '2']]],
				['notify_custom', ['user' => 'anna', 'message' => 'or-3-4', 'body' => ['action' => 'batch', 'register' => '3', 'schema' => '4']]],
			],
			$queue->pushed
		);
	}//end testFlushSendsOneBatchHintPerCollectionToEachUser()

	public function testFlushWithoutAnAudienceFallsBackToTheUserlessPush(): void {
		$queue = $this->queue();
		(new CollectionHint())->flush($queue, 'or', [['register' => '1', 'schema' => '2']]);

		$this->assertSame(
			[['notify_custom', ['message' => 'or-1-2', 'body' => ['action' => 'batch', 'register' => '1', 'schema' => '2']]]],
			$queue->pushed
		);
	}//end testFlushWithoutAnAudienceFallsBackToTheUserlessPush()

	public function testTheTriggerLookupFiltersOnTheSubjectItNames(): void {
		$this->assertSame(
			['trigger_register' => 'zaken', 'trigger_schema' => 'zaak'],
			(new TriggerLookup('object.created', 'zaken', 'zaak'))->subjectColumns()
		);
	}//end testTheTriggerLookupFiltersOnTheSubjectItNames()

	public function testAnEmptyOrMissingSubjectIsNotFilteredOn(): void {
		$this->assertSame([], (new TriggerLookup('object.created'))->subjectColumns());
		$this->assertSame(['trigger_schema' => 'zaak'], (new TriggerLookup('object.created', '', 'zaak'))->subjectColumns());
		$this->assertSame(['trigger_register' => 'zaken'], (new TriggerLookup('object.created', 'zaken', '', 'org-1'))->subjectColumns());
	}//end testAnEmptyOrMissingSubjectIsNotFilteredOn()

	public function testAPlainListOfFieldsIsTheGroupBy(): void {
		$this->assertSame(['status', 'year'], AggregationQueryShape::groupByFields(['status', 'year']));
	}//end testAPlainListOfFieldsIsTheGroupBy()

	public function testTheCrossTabShapeGivesItsFieldsAsAList(): void {
		$this->assertSame(['status', 'year'], AggregationQueryShape::groupByFields(['fields' => ['a' => 'status', 'b' => 'year'], 'field' => 'other']));
	}//end testTheCrossTabShapeGivesItsFieldsAsAList()

	public function testTheSingleFieldShapeGivesOneField(): void {
		$this->assertSame(['status'], AggregationQueryShape::groupByFields(['field' => 'status']));
		$this->assertSame(['status'], AggregationQueryShape::groupByFields(['fields' => 'status', 'field' => 'status']));
	}//end testTheSingleFieldShapeGivesOneField()

	public function testAnythingElseGroupsByNothing(): void {
		$this->assertSame([], AggregationQueryShape::groupByFields('status'));
		$this->assertSame([], AggregationQueryShape::groupByFields(null));
		$this->assertSame([], AggregationQueryShape::groupByFields(['by' => 'status']));
	}//end testAnythingElseGroupsByNothing()
}//end class
