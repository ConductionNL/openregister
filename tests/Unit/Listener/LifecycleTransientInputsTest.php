<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Lifecycle\ContextLifecycleActionInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Listener\LifecycleActionListener;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionExecutor;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionRegistry;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransientInputs;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An app-style closing action: it refuses a close without a `resultType` input and removes the input it read.
 */
class ClosingNeedsAResult implements ContextLifecycleActionInterface {
	public function execute(LifecycleActionContext $context): array {
		$case = $context->objectData;
		$result = ($case['resultType'] ?? null);
		unset($case['resultType']);
		if (is_string($result) === false || $result === '') {
			throw new HookStoppedException(message: 'Pick a result before closing this case.');
		}

		$case['result'] = $result;
		return $case;
	}
}

/**
 * An action that reads nothing and passes the payload on unchanged.
 */
class PassThrough implements ContextLifecycleActionInterface {
	public function execute(LifecycleActionContext $context): array {
		return $context->objectData;
	}
}

/**
 * REQ-FESR-019: inputs held for an object reach its transition's actions and are never saved.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-passes-transient-transition-inputs-to-the-apps-lifecycle-actions-req-fesr-019
 */
class LifecycleTransientInputsTest extends TestCase {
	private LifecycleTransientInputs $inputs;

	protected function setUp(): void {
		$this->inputs = new LifecycleTransientInputs();
	}

	private function listener(string $actionName, object $action): LifecycleActionListener {
		$schema = new Schema();
		$schema->setId(3);
		$schema->setSlug('case');
		$schema->setConfiguration([
			'x-openregister-lifecycle' => [
				'field' => 'status',
				'transitions' => ['close' => ['from' => ['open'], 'to' => 'closed', 'actions' => [['action' => $actionName]]]],
			],
		]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);
		$registry = $this->createMock(LifecycleActionRegistry::class);
		$registry->method('resolve')->willReturn($action);
		$logger = $this->createMock(LoggerInterface::class);

		return new LifecycleActionListener(
			new LifecycleEditReader(new SchemaReading($schemas, $logger), new LifecycleTransitionResolver(new \OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext())),
			new LifecycleActionExecutor($registry, $logger),
			$logger,
			$this->inputs
		);
	}

	/**
	 * @return array{0: ObjectEntity, 1: ObjectUpdatingEvent}
	 */
	private function closingMove(array $data = []): array {
		$old = new ObjectEntity();
		$old->setSchema('case');
		$old->setUuid('case-1');
		$old->setObject(['status' => 'open', 'title' => 'A case']);
		$new = new ObjectEntity();
		$new->setSchema('case');
		$new->setUuid('case-1');
		$new->setObject(array_merge(['status' => 'closed', 'title' => 'A case'], $data));

		return [$new, new ObjectUpdatingEvent(newObject: $new, oldObject: $old)];
	}

	public function testAHeldInputReachesTheActionAndIsNotSaved(): void {
		[$new, $event] = $this->closingMove();
		$this->inputs->hold(uuid: 'case-1', inputs: ['resultType' => 'granted']);

		$this->listener('close-case', new ClosingNeedsAResult())->handle($event);

		self::assertSame('granted', $new->getObject()['result']);
		self::assertArrayNotHasKey('resultType', $new->getObject());
	}

	public function testWithoutTheInputTheAppsRuleStillRefusesTheMove(): void {
		[, $event] = $this->closingMove();
		$this->expectException(HookStoppedException::class);

		$this->listener('close-case', new ClosingNeedsAResult())->handle($event);
	}

	public function testAnUnconsumedInputIsNeverSaved(): void {
		[$new, $event] = $this->closingMove();
		$this->inputs->hold(uuid: 'case-1', inputs: ['note' => 'imported']);

		$this->listener('pass', new PassThrough())->handle($event);

		self::assertArrayNotHasKey('note', $new->getObject());
		self::assertSame('closed', $new->getObject()['status']);
	}

	public function testAnInputDoesNotOverrideAValueTheObjectCarries(): void {
		[$new, $event] = $this->closingMove(['title' => 'Kept']);
		$this->inputs->hold(uuid: 'case-1', inputs: ['title' => 'Input']);

		$this->listener('pass', new PassThrough())->handle($event);

		self::assertSame('Kept', $new->getObject()['title']);
	}

	public function testInputsHeldForAnotherObjectDoNotReachThisOne(): void {
		[, $event] = $this->closingMove();
		$this->inputs->hold(uuid: 'case-2', inputs: ['resultType' => 'granted']);
		$this->expectException(HookStoppedException::class);

		$this->listener('close-case', new ClosingNeedsAResult())->handle($event);
	}

	public function testReleaseRestoresTheOuterInputsAndThenNone(): void {
		$this->inputs->hold(uuid: 'case-1', inputs: ['a' => 1]);
		$this->inputs->hold(uuid: 'case-1', inputs: ['b' => 2]);
		self::assertSame(['b' => 2], $this->inputs->inputsFor(uuid: 'case-1'));

		$this->inputs->release(uuid: 'case-1');
		self::assertSame(['a' => 1], $this->inputs->inputsFor(uuid: 'case-1'));

		$this->inputs->release(uuid: 'case-1');
		$this->inputs->release(uuid: 'case-1');
		self::assertSame([], $this->inputs->inputsFor(uuid: 'case-1'));
	}
}
