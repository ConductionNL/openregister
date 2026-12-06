<?php

/**
 * OpenRegister StateFieldRuleListenerSchemaOutcomesTest
 *
 * The branches no other test ran: an object without a schema reference, a
 * schema that cannot be loaded, and the run-log trace of a refusal whose named
 * condition could not be resolved.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Listener\StateFieldRuleListener;
use OCA\OpenRegister\Listener\Support\StateFieldRulePlatform;
use OCA\OpenRegister\Service\Lifecycle\StateConditionEvaluatorInterface;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Schema lookup outcomes and the unresolved-condition trace of StateFieldRuleListener.
 */
class StateFieldRuleListenerSchemaOutcomesTest extends TestCase {

	/**
	 * A creating event for an object on the given schema reference.
	 *
	 * @param string|null $schemaRef The object's schema reference.
	 *
	 * @return ObjectCreatingEvent The event.
	 */
	private static function creating(?string $schemaRef): ObjectCreatingEvent {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('5');
		if ($schemaRef !== null) {
			$object->setSchema($schemaRef);
		}

		$object->setObject(['status' => 'done']);
		return new ObjectCreatingEvent($object);
	}//end creating()

	/**
	 * A listener whose condition evaluator refuses every save with the given refusal.
	 *
	 * @param SchemaMapperInterface    $schemas  The schema lookup.
	 * @param LoggerInterface          $logger   The logger.
	 * @param RuleRunRecorderInterface $recorder The run log.
	 * @param array<string,mixed>      $refusal  The refusal the conditions report.
	 *
	 * @return StateFieldRuleListener The listener.
	 */
	private function listener(
		SchemaMapperInterface $schemas,
		LoggerInterface $logger,
		RuleRunRecorderInterface $recorder,
		array $refusal=['code' => 'condition', 'state' => 'done', 'message' => 'm']
	): StateFieldRuleListener {
		$resolver = $this->createStub(StateFieldRuleResolverInterface::class);
		$resolver->method('annotationOf')->willReturn(['field' => 'status', 'states' => []]);
		$resolver->method('stateOf')->willReturnCallback(static fn (array $annotation, array $data): ?string => ($data['status'] ?? null));
		$resolver->method('resolveFromAnnotation')->willReturn(new StateFieldRules());
		$conditions = $this->createStub(StateConditionEvaluatorInterface::class);
		$conditions->method('refusal')->willReturn($refusal);

		return new StateFieldRuleListener(new StateFieldRulePlatform($schemas, $recorder, $logger), $resolver, $conditions);
	}//end listener()

	/**
	 * An object without a schema reference is never looked up and never refused.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsLeftAlone(): void {
		foreach ([null, ''] as $ref) {
			$schemas = $this->createMock(SchemaMapperInterface::class);
			$schemas->expects(self::never())->method('find');
			$event = self::creating($ref);

			$this->listener($schemas, $this->createMock(LoggerInterface::class), $this->createStub(RuleRunRecorderInterface::class))->handle($event);

			self::assertFalse($event->isPropagationStopped());
			self::assertSame([], $event->getErrors());
		}
	}//end testAnObjectWithoutASchemaIsLeftAlone()

	/**
	 * A schema that cannot be loaded is logged with its reference and lets the save through.
	 *
	 * @return void
	 */
	public function testASchemaThatCannotBeLoadedIsLoggedAndPasses(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects(self::once())->method('find')->with('7')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('State field rule listener could not load schema "7": gone');
		$event = self::creating('7');

		$this->listener($schemas, $logger, $this->createStub(RuleRunRecorderInterface::class))->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getErrors());
	}//end testASchemaThatCannotBeLoadedIsLoggedAndPasses()

	/**
	 * An unresolved named condition is traced by its clause, not by the lifecycle field.
	 *
	 * @return void
	 */
	public function testAnUnresolvedConditionIsTracedByItsClause(): void {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$rows = [];
		$recorder = $this->createStub(RuleRunRecorderInterface::class);
		$recorder->method('record')->willReturnCallback(
			static function (RuleRunSubject $subject, RuleTrace $trace) use (&$rows): void {
				$rows[] = $trace;
			}
		);
		$refusal = [
			'code' => 'state-entry-condition',
			'field' => 'status',
			'state' => 'done',
			'message' => 'names condition "compleet", which could not be evaluated',
			'clause' => '$condition:compleet',
			'unresolved' => ['condition' => 'compleet', 'reason' => 'not declared'],
		];
		$event = self::creating('7');

		$this->listener($schemas, $this->createMock(LoggerInterface::class), $recorder, $refusal)->handle($event);

		self::assertTrue($event->isPropagationStopped());
		self::assertSame($refusal, $event->getErrors());
		self::assertCount(1, $rows);
		self::assertSame('$condition:compleet', $rows[0]->getOperand());
		self::assertSame($refusal['message'], $rows[0]->getMessage());
	}//end testAnUnresolvedConditionIsTracedByItsClause()
}//end class
