<?php

/**
 * ObjectWriteSimulatedValidation: a dry-run write is refused for what the real write would refuse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteValidationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaCheck;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSimulatedValidation;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-simulated-write-is-validated-like-the-real-write-req-fesr-022
 */
class ObjectWriteSimulatedValidationTest extends TestCase {

	/**
	 * @param array<string, mixed>|null $configuration
	 * @param array<string, mixed>      $config
	 * @param list<string>              $required
	 * @param array<string, mixed>      $properties
	 */
	private function plan(?array $configuration = null, bool $hard = false, array $config = [], array $required = [], array $properties = []): ObjectWritePlan {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		$schema->setHardValidation($hard);
		$schema->setRequired($required);
		$schema->setProperties($properties);

		return new ObjectWritePlan($config, $this->createMock(IUser::class), $this->createMock(Register::class), $schema);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function item(string $outcome, array $payload, ?ObjectEntity $matched = null): ObjectWriteItem {
		$item          = new ObjectWriteItem([], 0);
		$item->outcome = $outcome;
		$item->payload = $payload;
		$item->matched = $matched;

		return $item;
	}

	private function stored(array $object, ?string $status = null): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($object);
		if ($status !== null) {
			$entity->setStatus($status);
		}

		return $entity;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function lifecycle(): array {
		return ['x-openregister-lifecycle' => ['field' => 'state', 'initial' => 'new', 'createStates' => ['imported', 3, '']]];
	}

	public function testANewObjectMayStartInItsInitialOrADeclaredCreateState(): void {
		$check = new ObjectWriteSimulatedValidation(null);

		$check->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, ['state' => 'new']));
		$check->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, ['state' => 'imported']));
		$check->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, ['state' => '']));
		$check->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, []));
		$this->addToAssertionCount(4);
	}

	public function testANewObjectInAnotherStateIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('A new object starts in "new"; "closed" cannot be set when it is created.');

		(new ObjectWriteSimulatedValidation(null))->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, ['state' => 'closed']));
	}

	public function testANonTextStartStateIsNamedAsSuch(): void {
		$this->expectExceptionMessage('"a non-text value" cannot be set');

		(new ObjectWriteSimulatedValidation(null))->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::CREATED, ['state' => ['x']]));
	}

	public function testTheStartStateIsNotCheckedWhenItCannotApply(): void {
		$check = new ObjectWriteSimulatedValidation(null);
		$item  = fn (): ObjectWriteItem => $this->item(FlowWriteOutcomes::CREATED, ['status' => 'closed', 'state' => 'closed']);

		$check->check($this->plan($this->lifecycle(), config: ['lifecycle' => 'import']), $item());
		$check->check($this->plan($this->lifecycle()), $this->item(FlowWriteOutcomes::UPDATED, ['state' => 'closed']));
		$check->check($this->plan(['x-openregister-lifecycle' => ['initial' => '@ref.start']]), $item());
		$check->check($this->plan(['x-openregister-lifecycle' => ['initial' => '']]), $item());
		$check->check($this->plan(['x-openregister-lifecycle' => 'text']), $item());
		$check->check($this->plan(null), $item());
		$check->check($this->plan(['x-openregister-lifecycle' => ['initial' => 'new', 'createStates' => ['a' => 'closed']]]), $this->item(FlowWriteOutcomes::CREATED, ['status' => 'new']));
		$this->addToAssertionCount(7);
	}

	public function testAHardValidatedSchemaAsksTheValidatorWithTheWouldSaveObject(): void {
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$validator->expects($this->once())->method('refusal')
			->with($this->callback(static fn (array $object): bool => [$object['a'], $object['b'], $object['c']] === [1, 3, 4]), $this->callback(static fn (SchemaCheck $check): bool => $check->notSupplied === []))
			->willReturn('b is too big');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('b is too big');

		(new ObjectWriteSimulatedValidation($validator))->check(
			$this->plan(hard: true),
			$this->item(FlowWriteOutcomes::UPDATED, ['b' => 3, 'c' => 4], $this->stored(['a' => 1, 'b' => 2]))
		);
	}

	public function testAReplacingWriteIsCheckedOnThePayloadAlone(): void {
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$validator->expects($this->once())->method('refusal')->with(['b' => 3])->willReturn(null);
		$plan          = $this->plan(hard: true);
		$plan->replace = true;

		(new ObjectWriteSimulatedValidation($validator))->check($plan, $this->item(FlowWriteOutcomes::UPDATED, ['b' => 3], $this->stored(['a' => 1])));
	}

	public function testADraftExcusesEveryRequiredField(): void {
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$validator->expects($this->once())->method('refusal')
			->with($this->anything(), $this->callback(static fn (SchemaCheck $check): bool => $check->notSupplied === ['title' => 'draft', 'owner' => 'draft']))
			->willReturn(null);

		(new ObjectWriteSimulatedValidation($validator))->check(
			$this->plan(required: ['title'], properties: ['owner' => ['required' => true], 'note' => ['required' => false], 'raw' => 'x']),
			$this->item(FlowWriteOutcomes::CREATED, ['@self' => ['status' => ObjectEntity::STATUS_DRAFT]])
		);
	}

	public function testAStoredDraftIsCheckedEvenWithoutHardValidation(): void {
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$validator->expects($this->once())->method('refusal')->willReturn(null);

		(new ObjectWriteSimulatedValidation($validator))->check(
			$this->plan(),
			$this->item(FlowWriteOutcomes::UPDATED, ['b' => 1], $this->stored([], ObjectEntity::STATUS_DRAFT))
		);
	}

	public function testNoValidationForAnUnvalidatedSchemaAnUnwrittenItemOrNoValidator(): void {
		$validator = $this->createMock(ObjectWriteValidationInterface::class);
		$validator->expects($this->never())->method('refusal');
		$check = new ObjectWriteSimulatedValidation($validator);

		$check->check($this->plan(), $this->item(FlowWriteOutcomes::UPDATED, ['b' => 1], $this->stored([])));
		$check->check($this->plan(), $this->item(FlowWriteOutcomes::CREATED, ['@self' => ['status' => 'published']]));
		$check->check($this->plan(hard: true), $this->item(FlowWriteOutcomes::UNCHANGED, ['b' => 1]));
		$check->check($this->plan(hard: true), $this->item(FlowWriteOutcomes::SKIPPED, ['b' => 1]));
		(new ObjectWriteSimulatedValidation(null))->check($this->plan(hard: true), $this->item(FlowWriteOutcomes::CREATED, ['b' => 1]));
	}
}
