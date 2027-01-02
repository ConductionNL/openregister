<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A due moment is claimed once and its object re-saved as the system under the scheduled cause.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Calculation\Moment\MomentFiring;
use OCA\OpenRegister\Service\Calculation\Moment\MomentResave;
use OCA\OpenRegister\Service\Calculation\Moment\RuleMomentDispatch;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for moment firing (design D-4).
 */
#[CoversClass(MomentFiring::class)]
#[CoversClass(MomentResave::class)]
final class MomentFiringTest extends TestCase {

	private CalculationMomentMapper&MockObject $moments;

	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The causes the saves ran under.
	 *
	 * @var list<string>
	 */
	private array $causes = [];

	private ?RuleMomentDispatch $rules = null;

	protected function setUp(): void {
		$this->moments = $this->createMock(CalculationMomentMapper::class);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		(new WriteCause())->reset();
	}//end setUp()

	private function firing(): MomentFiring {
		$schema = new Schema();
		$schema->setProperties(['isOverdue' => ['type' => 'boolean']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$types = $this->createMock(StringTypedValuesRestorerInterface::class);
		$types->method('restoreStringTypedValues')->willReturnArgument(0);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($this->objects);

		$resave = new MomentResave($schemas, $types, $container);

		return new MomentFiring($this->moments, $resave, $this->rules ?? $this->createMock(RuleMomentDispatch::class), $this->createMock(LoggerInterface::class));
	}//end firing()

	private function moment(string $subject = 'calc:isOverdue'): CalculationMoment {
		$moment = new CalculationMoment();
		$moment->setId(5);
		$moment->setObjectUuid('case-1');
		$moment->setRegisterId(7);
		$moment->setSchemaId(12);
		$moment->setSubject($subject);
		$moment->setDueAt(new \DateTime('2027-01-05T17:00:00+00:00'));
		return $moment;
	}//end moment()

	private function stored(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$object->setObject(['dueDate' => '2027-01-05T17:00:00+00:00', 'isOverdue' => false]);
		return $object;
	}//end stored()

	public function testADueMomentReSavesItsObjectOnceAsTheSystem(): void {
		$this->moments->method('findDue')->willReturn([$this->moment()]);
		$this->moments->expects($this->once())->method('claim')->willReturn(true);
		$this->objects->expects($this->once())->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy): ObjectEntity {
				$this->assertSame('case-1', $id);
				$this->assertFalse($options->audit);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return $this->stored();
			}
		);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy): ObjectEntity {
				$this->causes[] = (new WriteCause())->current()['cause'];
				$this->assertSame('case-1', $options->uuid);
				$this->assertFalse($object['isOverdue']);
				$this->assertFalse($_rbac);
				return $this->stored();
			}
		);

		$result = $this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 200);

		$this->assertSame(['fired' => 1, 'gone' => 0, 'failed' => 0, 'skipped' => 0, 'truncated' => false], $result);
		$this->assertSame([WriteCause::SCHEDULED], $this->causes);
	}//end testADueMomentReSavesItsObjectOnceAsTheSystem()

	public function testAMomentClaimedByAnotherRunnerIsNotFired(): void {
		$this->moments->method('findDue')->willReturn([$this->moment()]);
		$this->moments->method('claim')->willReturn(false);
		$this->objects->expects($this->never())->method('saveObject');

		$result = $this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 200);

		$this->assertSame(1, $result['skipped']);
		$this->assertSame(0, $result['fired']);
	}//end testAMomentClaimedByAnotherRunnerIsNotFired()

	public function testAnObjectThatIsGoneLosesItsMoments(): void {
		$this->moments->method('findDue')->willReturn([$this->moment()]);
		$this->moments->method('claim')->willReturn(true);
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->moments->expects($this->once())->method('deleteForObject')->with('case-1');
		$this->objects->expects($this->never())->method('saveObject');

		$this->assertSame(1, $this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 200)['gone']);
	}//end testAnObjectThatIsGoneLosesItsMoments()

	public function testAFailedFiringIsTriedAgainAnHourLater(): void {
		$this->moments->method('findDue')->willReturn([$this->moment()]);
		$this->moments->method('claim')->willReturn(true);
		$this->objects->method('find')->willReturn($this->stored());
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('database away'));

		$retried = null;
		$this->moments->expects($this->once())->method('retry')->willReturnCallback(
			function (CalculationMoment $moment, DateTimeInterface $dueAt) use (&$retried): CalculationMoment {
				$retried = $dueAt->format(DATE_ATOM);
				return $moment;
			}
		);

		$result = $this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 200);

		$this->assertSame(1, $result['failed']);
		$this->assertSame('2027-01-05T18:03:00+00:00', $retried);
	}//end testAFailedFiringIsTriedAgainAnHourLater()

	public function testARuleMomentGoesToTheRuleDispatch(): void {
		$this->moments->method('findDue')->willReturn([$this->moment('rule:dueSoon'), $this->moment('rule:removed')]);
		$this->moments->method('claim')->willReturn(true);
		$this->objects->method('find')->willReturn($this->stored());
		$this->objects->expects($this->never())->method('saveObject');

		$rules = $this->createMock(RuleMomentDispatch::class);
		$rules->expects($this->exactly(2))->method('fire')->willReturnCallback(
			static fn (CalculationMoment $moment): bool => $moment->getSubject() === 'rule:dueSoon'
		);
		$this->rules = $rules;

		$result = $this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 200);

		$this->assertSame(1, $result['fired']);
		$this->assertSame(1, $result['skipped']);
	}//end testARuleMomentGoesToTheRuleDispatch()

	public function testAFullBatchSaysItWasTruncated(): void {
		$this->moments->method('findDue')->willReturn([$this->moment(), $this->moment('calc:other')]);
		$this->moments->method('claim')->willReturn(false);

		$this->assertTrue($this->firing()->fire(new DateTimeImmutable('2027-01-05T17:03:00+00:00'), 2)['truncated']);
	}//end testAFullBatchSaysItWasTruncated()
}//end class
