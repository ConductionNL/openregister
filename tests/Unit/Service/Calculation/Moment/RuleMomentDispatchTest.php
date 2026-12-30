<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A rule moment on a read-time field dispatches that rule once with the values around the crossing.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\Moment;

use DateTime;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleDispatcherInterface;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilderInterface;
use OCA\OpenRegister\Service\Calculation\Moment\MomentArming;
use OCA\OpenRegister\Service\Calculation\Moment\MomentResave;
use OCA\OpenRegister\Service\Calculation\Moment\RuleMomentDispatch;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for firing a rule moment.
 */
#[CoversClass(RuleMomentDispatch::class)]
final class RuleMomentDispatchTest extends TestCase {

	private NotificationRuleDispatcherInterface&MockObject $dispatcher;

	private MomentArming&MockObject $arming;

	private MomentResave&MockObject $resave;

	protected function setUp(): void {
		$this->dispatcher = $this->createMock(NotificationRuleDispatcherInterface::class);
		$this->arming     = $this->createMock(MomentArming::class);
		$this->resave     = $this->createMock(MomentResave::class);
	}//end setUp()

	private function dispatch(bool $materialised): RuleMomentDispatch {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-calculations'  => [
					'daysLeft' => [
						'materialise' => $materialised,
						'expression'  => ['dateDiff' => ['from' => 'now', 'to' => ['prop' => 'dueDate'], 'unit' => 'days']],
					],
				],
				'x-openregister-notifications' => [
					'dueSoon' => ['trigger' => ['type' => 'calculatedChange', 'field' => 'daysLeft', 'condition' => ['lte' => 14], 'previously' => ['gt' => 14]]],
					'other'   => ['trigger' => ['type' => 'calculatedChange', 'field' => 'daysLeft', 'condition' => ['lte' => 14]]],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$payloads = $this->createMock(CalculationPayloadBuilderInterface::class);
		$payloads->method('build')->willReturnCallback(static fn (ObjectEntity $object): array => $object->getObject());

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new RuleMomentDispatch(
			$schemas,
			new CalculationEvaluator(new PlaceholderResolver($session)),
			$payloads,
			$this->dispatcher,
			$this->arming,
			$this->resave
		);
	}//end dispatch()

	private function moment(string $subject): CalculationMoment {
		$moment = new CalculationMoment();
		$moment->setObjectUuid('case-1');
		$moment->setSchemaId(12);
		$moment->setSubject($subject);
		$moment->setDueAt(new DateTime('2027-02-14T23:00:00+00:00'));
		return $moment;
	}//end moment()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setObject(['dueDate' => '2027-03-01T09:30:00+00:00']);
		return $object;
	}//end object()

	public function testARuleOnAReadTimeFieldIsDispatchedAloneAroundTheCrossing(): void {
		$seen = [];
		$this->dispatcher->expects($this->once())->method('dispatchWithSchema')->willReturnCallback(
			static function (ObjectEntity $object, string $trigger, array $context, Schema $schema) use (&$seen): void {
				$seen = ['trigger' => $trigger, 'context' => $context, 'rules' => array_keys($schema->getConfiguration()['x-openregister-notifications'])];
			}
		);
		$this->arming->expects($this->once())->method('arm');
		$this->resave->expects($this->never())->method('resave');

		$this->assertTrue($this->dispatch(false)->fire($this->moment('rule:dueSoon'), $this->object()));

		$this->assertSame('calculatedChange', $seen['trigger']);
		$this->assertSame(['dueSoon'], $seen['rules']);
		$this->assertSame('2027-03-01T09:30:00+00:00', $seen['context']['_newData']['dueDate']);
		$this->assertIsInt($seen['context']['_newData']['daysLeft']);
		$this->assertIsInt($seen['context']['_oldData']['daysLeft']);
	}//end testARuleOnAReadTimeFieldIsDispatchedAloneAroundTheCrossing()

	public function testARuleOnAStoredFieldReSavesTheObject(): void {
		$this->resave->expects($this->once())->method('resave');
		$this->dispatcher->expects($this->never())->method('dispatchWithSchema');

		$this->assertTrue($this->dispatch(true)->fire($this->moment('rule:dueSoon'), $this->object()));
	}//end testARuleOnAStoredFieldReSavesTheObject()

	public function testARuleNoLongerDeclaredFiresNothing(): void {
		$this->resave->expects($this->never())->method('resave');
		$this->dispatcher->expects($this->never())->method('dispatchWithSchema');

		$this->assertFalse($this->dispatch(false)->fire($this->moment('rule:removed'), $this->object()));
	}//end testARuleNoLongerDeclaredFiresNothing()
}//end class
