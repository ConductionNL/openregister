<?php

/**
 * ObjectWriteLifecycleImport: an object-write step that imports lifecycle states or passes transition inputs.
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
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleOffEdgeMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteLifecycleImport;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlatform;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
 */
class ObjectWriteLifecycleImportTest extends TestCase {

	private function import(
		?LifecycleStatesKeeperInterface $keeper = null,
		?LifecycleOffEdgeMoveInterface $move = null,
		?LifecycleTransientInputsInterface $inputs = null,
	): ObjectWriteLifecycleImport {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$platform = new ObjectWritePlatform(
			userManager: $this->createMock(IUserManager::class),
			appConfig: $this->createMock(IAppConfig::class),
			lifecycleKeeper: $keeper,
			lifecycleMove: $move,
			transientInputs: $inputs,
		);

		return new ObjectWriteLifecycleImport($platform, $l10n);
	}

	private function stored(string $status): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setObject(['status' => $status]);

		return $object;
	}

	/**
	 * @param array<string, mixed>|null $configuration
	 */
	private function plan(?array $configuration): ObjectWritePlan {
		$schema = $this->createMock(Schema::class);
		$schema->method('getConfiguration')->willReturn($configuration);
		$plan          = new ObjectWritePlan([], $this->createMock(IUser::class), $this->createMock(Register::class), $schema);
		$plan->context = [FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY => 'flow-9', 'runUuid' => 'run-3'];

		return $plan;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function item(array $payload, ?ObjectEntity $matched): ObjectWriteItem {
		$item          = new ObjectWriteItem([], 0);
		$item->payload = $payload;
		$item->matched = $matched;

		return $item;
	}

	public function testAWriteRunsWhileTheKeeperKeepsStates(): void {
		$created = new ObjectEntity();
		$keeper  = $this->createMock(LifecycleStatesKeeperInterface::class);
		$keeper->expects($this->once())->method('keepingStates')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		$this->assertSame($created, $this->import(keeper: $keeper)->keepingStates(write: static fn (): ObjectEntity => $created));
	}

	public function testAWriteWithoutAKeeperIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('imports lifecycle states, and this OpenRegister cannot.');

		$this->import()->keepingStates(write: static fn (): ObjectEntity => new ObjectEntity());
	}

	public function testInputsAreHeldForTheMatchedObjectDuringTheWriteAndReleasedAfter(): void {
		$carrier = $this->createMock(LifecycleTransientInputsInterface::class);
		$carrier->expects($this->once())->method('hold')->with('obj-1', ['reason' => 'sync']);
		$carrier->expects($this->once())->method('release')->with('obj-1');
		$item         = $this->item([], $this->stored('open'));
		$item->inputs = ['reason' => 'sync'];
		$written      = new ObjectEntity();

		$this->assertSame($written, $this->import(inputs: $carrier)->withInputs($item, static fn (): ObjectEntity => $written));
	}

	public function testInputsAreReleasedEvenWhenTheWriteFails(): void {
		$carrier = $this->createMock(LifecycleTransientInputsInterface::class);
		$carrier->expects($this->once())->method('release')->with('obj-1');
		$item         = $this->item([], $this->stored('open'));
		$item->inputs = ['reason' => 'sync'];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('write failed');

		$this->import(inputs: $carrier)->withInputs($item, static function (): never {
			throw new RuntimeException('write failed');
		});
	}

	public function testWithoutInputsOrAMatchTheWriteRunsPlain(): void {
		$written = new ObjectEntity();
		$noMatch = $this->item([], null);
		$noMatch->inputs = ['a' => 1];

		$this->assertSame($written, $this->import()->withInputs($this->item([], $this->stored('open')), static fn (): ObjectEntity => $written));
		$this->assertSame($written, $this->import()->withInputs($noMatch, static fn (): ObjectEntity => $written));
	}

	public function testInputsWithoutACarrierAreRefused(): void {
		$item         = $this->item([], $this->stored('open'));
		$item->inputs = ['a' => 1];

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('passes transition inputs, and this OpenRegister cannot.');

		$this->import()->withInputs($item, static fn (): ObjectEntity => new ObjectEntity());
	}

	public function testANewStateMovesTheStoredObjectOffTheEdgesFirst(): void {
		$move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$move->expects($this->once())->method('moveOffTheEdgesWith')
			->with('obj-1', ['toState' => 'closed', 'app' => 'openregister', 'reason' => 'Imported by flow flow-9, run run-3.', 'with' => []])
			->willReturn(new ObjectEntity());

		$this->import(move: $move)->beforeUpdate(
			$this->plan(['x-openregister-lifecycle' => ['field' => 'status']]),
			$this->item(['status' => 'closed'], $this->stored('open'))
		);
	}

	public function testTheDefaultStateFieldIsStatusAndAMissingRunReadsAsAQuestionMark(): void {
		$move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$move->expects($this->once())->method('moveOffTheEdgesWith')
			->with('obj-1', ['toState' => 'closed', 'app' => 'openregister', 'reason' => 'Imported by flow ?, run ?.', 'with' => []])
			->willReturn(new ObjectEntity());
		$plan          = $this->plan(['x-openregister-lifecycle' => []]);
		$plan->context = [];

		$this->import(move: $move)->beforeUpdate($plan, $this->item(['status' => 'closed'], $this->stored('open')));
	}

	public function testNoMoveWithoutALifecycleAMatchOrAChangedState(): void {
		$move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$move->expects($this->never())->method('moveOffTheEdgesWith');
		$import    = $this->import(move: $move);
		$lifecycle = ['x-openregister-lifecycle' => ['field' => 'status']];

		$import->beforeUpdate($this->plan(null), $this->item(['status' => 'closed'], $this->stored('open')));
		$import->beforeUpdate($this->plan($lifecycle), $this->item(['status' => 'closed'], null));
		$import->beforeUpdate($this->plan($lifecycle), $this->item(['status' => 'open'], $this->stored('open')));
		$import->beforeUpdate($this->plan($lifecycle), $this->item(['status' => '  '], $this->stored('open')));
		$import->beforeUpdate($this->plan($lifecycle), $this->item(['status' => 3], $this->stored('open')));
	}

	/**
	 * An import that also changes the fields the lifecycle's edges are picked by (the case type, the
	 * variant, the pinned template) moves them with the state, so the new state is judged by the
	 * new type's edges.
	 *
	 * @return void
	 */
	public function testTheFieldsThatPickTheEdgesMoveWithTheState(): void {
		$move = $this->createMock(LifecycleOffEdgeMoveInterface::class);
		$move->expects($this->once())->method('moveOffTheEdgesWith')
			->with('obj-1', ['toState' => 'new-type-first', 'app' => 'openregister', 'reason' => 'Imported by flow flow-9, run run-3.', 'with' => ['caseType' => 'type-b', 'template' => 'tpl-b']])
			->willReturn(new ObjectEntity());
		$lifecycle = ['x-openregister-lifecycle' => [
			'field' => 'status',
			'edges' => ['schema' => 'workflowTemplate', 'pin' => 'template', 'match' => ['caseType' => 'caseType', 'variant' => 'variant'], 'list' => 'transitions'],
		]];

		$this->import(move: $move)->beforeUpdate(
			$this->plan($lifecycle),
			$this->item(['status' => 'new-type-first', 'caseType' => 'type-b', 'template' => 'tpl-b', 'title' => 'unrelated'], $this->stored('open'))
		);
	}

	public function testANewStateWithoutAMoverIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('imports lifecycle states, and this OpenRegister cannot.');

		$this->import()->beforeUpdate(
			$this->plan(['x-openregister-lifecycle' => ['field' => 'status']]),
			$this->item(['status' => 'closed'], $this->stored('open'))
		);
	}
}
