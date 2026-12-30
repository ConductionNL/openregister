<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A save hands the object, its schema and the evaluated payload to moment arming (design D-4).
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\CalculationOnSaveListener;
use OCA\OpenRegister\Listener\Support\CalculationOnSaveEngine;
use OCA\OpenRegister\Listener\Support\CalculationOnSaveLookups;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilderInterface;
use OCA\OpenRegister\Service\Calculation\Moment\MomentArming;
use OCA\OpenRegister\Service\Calculation\Moment\SavedObject;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\SequenceService;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The save listener arms moments after it materialised the calculations.
 */
final class CalculationOnSaveMomentsTest extends TestCase {

	/**
	 * A listener over a schema with one materialised overdue flag.
	 *
	 * @param MomentArming    $moments The arming service.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return CalculationOnSaveListener The listener.
	 */
	private function listener(MomentArming $moments, LoggerInterface $logger): CalculationOnSaveListener {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-calculations' => [
					'isOverdue' => ['materialise' => true, 'expression' => ['gte' => [['now' => true], ['prop' => 'dueDate']]]],
				],
			]
		);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$payloads = $this->createMock(CalculationPayloadBuilderInterface::class);
		$payloads->method('build')->willReturnCallback(static fn (ObjectEntity $object): array => $object->getObject());
		$payloads->method('stripSyntheticKeys')->willReturnArgument(0);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		return new CalculationOnSaveListener(
			new CalculationOnSaveLookups($schemas, $this->createMock(RegisterMapper::class), $this->createMock(SequenceService::class), $logger),
			new CalculationOnSaveEngine(new CalculationEvaluator(new PlaceholderResolver($session)), $payloads),
			$this->createMock(RuleRunRecorderInterface::class),
			$moments
		);
	}//end listener()

	/**
	 * An object that is overdue.
	 *
	 * @return ObjectEntity The object.
	 */
	private function overdueObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setSchema('12');
		$object->setObject(['dueDate' => '2000-01-01T00:00:00+00:00']);

		return $object;
	}//end overdueObject()

	/**
	 * The arming sees the materialised value of the save, not the stored one.
	 *
	 * @return void
	 */
	public function testASaveArmsMomentsWithTheMaterialisedPayload(): void {
		$seen    = [];
		$moments = $this->createMock(MomentArming::class);
		$moments->expects($this->once())->method('arm')->willReturnCallback(
			static function (SavedObject $saved) use (&$seen): int {
				$seen = $saved->payload;
				return 1;
			}
		);

		$object = $this->overdueObject();
		$this->listener($moments, $this->createMock(LoggerInterface::class))->handle(new ObjectUpdatingEvent($object, clone $object));

		$this->assertTrue($seen['isOverdue']);
		$this->assertTrue($object->getObject()['isOverdue']);
	}//end testASaveArmsMomentsWithTheMaterialisedPayload()

	/**
	 * A failure while arming is logged and the save goes on with its materialised value.
	 *
	 * @return void
	 */
	public function testAFailureWhileArmingNeverFailsTheSave(): void {
		$moments = $this->createMock(MomentArming::class);
		$moments->method('arm')->willThrowException(new RuntimeException('table is missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('Moments not armed for case-1: table is missing'));

		$object = $this->overdueObject();
		$this->listener($moments, $logger)->handle(new ObjectUpdatingEvent($object, clone $object));

		$this->assertTrue($object->getObject()['isOverdue']);
	}//end testAFailureWhileArmingNeverFailsTheSave()
}//end class
