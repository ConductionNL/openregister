<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A save arms one moment per step temporal calculation; a closed object arms none and loses its moments.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\Moment;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\CalculationMomentMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\CalculatedChangeSides;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;
use OCA\OpenRegister\Service\Calculation\Moment\MomentArming;
use OCA\OpenRegister\Service\Calculation\Moment\NextChangeSearch;
use OCA\OpenRegister\Service\Calculation\Moment\RuleCrossings;
use OCA\OpenRegister\Service\Calculation\Moment\SavedObject;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for arming on save (design D-4).
 */
#[CoversClass(MomentArming::class)]
#[CoversClass(RuleCrossings::class)]
#[CoversClass(SavedObject::class)]
final class MomentArmingTest extends TestCase {

	/**
	 * The subjects and due instants the mapper was asked to arm.
	 *
	 * @var array<string, string>
	 */
	private array $armed = [];

	/**
	 * The objects whose moments were all deleted.
	 *
	 * @var list<string>
	 */
	private array $cleared = [];

	/**
	 * An arming service over a recording mapper.
	 *
	 * @return MomentArming The service.
	 */
	private function arming(): MomentArming {
		$mapper = $this->createMock(CalculationMomentMapper::class);
		$mapper->method('arm')->willReturnCallback(
			function (CalculationMoment $moment): CalculationMoment {
				$this->armed[$moment->getSubject()] = $moment->getDueAt()->format(DATE_ATOM);
				return $moment;
			}
		);
		$mapper->method('deleteForObject')->willReturnCallback(
			function (string $objectUuid): int {
				$this->cleared[] = $objectUuid;
				return 2;
			}
		);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$evaluator = new CalculationEvaluator(new PlaceholderResolver($session));

		return new MomentArming(
			moments: $mapper,
			search: new NextChangeSearch(),
			evaluator: $evaluator,
			temporal: new TemporalCalculations(),
			terminals: new LifecycleTerminals(),
			rules: new RuleCrossings(search: new NextChangeSearch(), temporal: new TemporalCalculations(), sides: new CalculatedChangeSides())
		);
	}//end arming()

	/**
	 * A case schema with an overdue flag (step), a days-left count (continuous) and a lifecycle.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'status'    => ['type' => 'string'],
				'dueDate'   => ['type' => 'string', 'format' => 'date-time'],
				'isOverdue' => ['type' => 'boolean'],
				'daysLeft'  => ['type' => 'integer'],
				'tier'      => ['type' => 'string', 'enum' => ['none', 'late']],
				'label'     => ['type' => 'string'],
			]
		);
		$schema->setConfiguration(
			[
				'x-openregister-lifecycle'    => ['field' => 'status', 'final' => ['closed']],
				'x-openregister-calculations' => [
					'isOverdue' => ['materialise' => true, 'expression' => ['gte' => [['now' => true], ['prop' => 'dueDate']]]],
					'daysLeft'  => ['materialise' => true, 'expression' => ['dateDiff' => ['from' => 'now', 'to' => ['prop' => 'dueDate'], 'unit' => 'days']]],
					'tier'      => ['materialise' => false, 'expression' => ['if' => [['gte' => [['now' => true], ['prop' => 'dueDate']]], 'late', 'none']]],
					'label'     => ['materialise' => true, 'expression' => ['prop' => 'status']],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * An object with this data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * A case saved at 10:00 with a due date the next day at 17:00 arms isOverdue at that 17:00, and only that.
	 *
	 * @return void
	 */
	public function testAnOverdueFlagIsArmedAtTheDeadline(): void {
		$data = ['status' => 'open', 'dueDate' => '2027-01-05T17:00:00+00:00'];

		$armed = $this->arming()->arm(
			new SavedObject(object: $this->object($data), schema: $this->schema(), payload: $data, savedAt: new DateTimeImmutable('2027-01-04T10:00:00+00:00'))
		);

		$this->assertSame(1, $armed);
		$this->assertSame(['calc:isOverdue' => '2027-01-05T17:00:00+00:00'], $this->armed);
		$this->assertSame([], $this->cleared);
	}//end testAnOverdueFlagIsArmedAtTheDeadline()

	/**
	 * A case in a terminal lifecycle state arms nothing and loses its moments.
	 *
	 * @return void
	 */
	public function testAClosedCaseHasNoMoments(): void {
		$data = ['status' => 'closed', 'dueDate' => '2027-01-05T17:00:00+00:00'];

		$armed = $this->arming()->arm(
			new SavedObject(object: $this->object($data), schema: $this->schema(), payload: $data, savedAt: new DateTimeImmutable('2027-01-04T10:00:00+00:00'))
		);

		$this->assertSame(0, $armed);
		$this->assertSame([], $this->armed);
		$this->assertSame(['case-1'], $this->cleared);
	}//end testAClosedCaseHasNoMoments()

	/**
	 * Only materialised calculations that read the clock and have a boolean or enum property are steps.
	 *
	 * @return void
	 */
	public function testOnlyMaterialisedStepCalculationsAreArmed(): void {
		$this->assertSame(['isOverdue'], array_keys($this->arming()->stepCalculations($this->schema())));
	}//end testOnlyMaterialisedStepCalculationsAreArmed()

	/**
	 * A due-soon rule on a read-time days-left count, saved 20 days ahead, is armed at the second it drops to 14.
	 *
	 * @return void
	 */
	public function testADueSoonRuleIsArmedAtItsCrossing(): void {
		$schema = $this->schema();
		$config = $schema->getConfiguration();
		$config['x-openregister-calculations']['daysLeft']['materialise'] = false;
		$config['x-openregister-notifications'] = [
			'dueSoon'  => ['trigger' => ['type' => 'calculatedChange', 'field' => 'daysLeft', 'condition' => ['lte' => 14], 'previously' => ['gt' => 14]]],
			'overdue'  => ['trigger' => ['type' => 'calculatedChange', 'field' => 'isOverdue', 'condition' => ['eq' => true]]],
			'off'      => ['enabled' => false, 'trigger' => ['type' => 'calculatedChange', 'field' => 'daysLeft', 'condition' => ['lte' => 3]]],
			'onCreate' => ['trigger' => ['type' => 'created']],
		];
		$schema->setConfiguration($config);
		$data = ['status' => 'open', 'dueDate' => '2027-03-01T09:30:00+00:00'];

		$this->arming()->arm(
			new SavedObject(object: $this->object($data), schema: $schema, payload: $data, savedAt: new DateTimeImmutable('2027-02-09T12:00:00+00:00'))
		);

		$this->assertSame(['calc:isOverdue', 'rule:dueSoon'], array_keys($this->armed));
		$due       = new DateTimeImmutable($this->armed['rule:dueSoon']);
		$daysLeft  = $config['x-openregister-calculations']['daysLeft']['expression'];
		$evaluator = new CalculationEvaluator(new PlaceholderResolver($this->createMock(IUserSession::class)));
		$at        = static fn (DateTimeImmutable $instant): mixed => $evaluator
			->atClock(new EvaluationClock(fixed: $instant))
			->evaluate($data, $daysLeft);

		$this->assertSame(14, $at($due));
		$this->assertSame(15, $at($due->modify('-1 second')));
	}//end testADueSoonRuleIsArmedAtItsCrossing()

	/**
	 * An object without a uuid yet arms nothing.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutUuidArmsNothing(): void {
		$object = new ObjectEntity();
		$object->setObject(['status' => 'open']);

		$this->assertSame(0, $this->arming()->arm(new SavedObject(object: $object, schema: $this->schema(), payload: [])));
		$this->assertSame([], $this->armed);
	}//end testAnObjectWithoutUuidArmsNothing()
}//end class
