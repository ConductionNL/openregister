<?php

/**
 * Tests for LifecycleEdgeVerdicts.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Lifecycle\LifecycleInputsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An edges-mode move list carries each edge guard's verdict for the reader.
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Lifecycle\GuardResult::class)]
class LifecycleEdgeVerdictsTest extends TestCase {

	/**
	 * The questions the guard was asked, as [action, userId].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $asked = [];

	/**
	 * A refused move is blocked with the guard's message; an allowed one and one without a guard stay as listed.
	 *
	 * @return void
	 */
	public function testARefusedMoveIsBlockedWithTheGuardsMessage(): void {
		$verdicts = new LifecycleEdgeVerdicts(
			guards: $this->registryAnswering(refused: ['close' => 'Pick a result first.']),
			logger: $this->createMock(LoggerInterface::class)
		);

		$marked = $verdicts->mark(
			available: [
				['action' => 'close', 'to' => 'b', 'requires' => 'App\\Guard', 'description' => null],
				['action' => 'move', 'to' => 'c', 'requires' => 'App\\Guard', 'description' => 'As written.'],
				['action' => 'free', 'to' => 'd', 'requires' => null, 'description' => null],
			],
			question: new LifecycleEdgeQuestion(object: ['status' => 'a'], userId: 'jan')
		);

		self::assertSame(['action' => 'close', 'to' => 'b', 'requires' => 'App\\Guard', 'description' => 'Pick a result first.', 'blocked' => true], $marked[0]);
		self::assertSame(['action' => 'move', 'to' => 'c', 'requires' => 'App\\Guard', 'description' => 'As written.'], $marked[1]);
		self::assertSame(['action' => 'free', 'to' => 'd', 'requires' => null, 'description' => null], $marked[2]);
		self::assertSame([['close', 'jan'], ['move', 'jan']], $this->asked);
	}//end testARefusedMoveIsBlockedWithTheGuardsMessage()

	/**
	 * A guard that cannot be asked leaves the move as listed and is logged; the save path still decides.
	 *
	 * @return void
	 */
	public function testAGuardThatCannotBeAskedLeavesTheMoveAsListed(): void {
		$registry = $this->createMock(LifecycleGuardRegistryInterface::class);
		$registry->method('resolve')->willThrowException(new RuntimeException('no such guard'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$listed = [['action' => 'close', 'to' => 'b', 'requires' => 'Missing\\Guard', 'description' => null]];
		$marked = (new LifecycleEdgeVerdicts(guards: $registry, logger: $logger))->mark(available: $listed, question: new LifecycleEdgeQuestion(object: [], userId: ''));

		self::assertSame($listed, $marked);
	}//end testAGuardThatCannotBeAskedLeavesTheMoveAsListed()

	/**
	 * A refusal without a message keeps the listed description and is still blocked.
	 *
	 * @return void
	 */
	public function testARefusalWithoutAMessageKeepsTheDescription(): void {
		$verdicts = new LifecycleEdgeVerdicts(
			guards: $this->registryAnswering(refused: ['close' => '']),
			logger: $this->createMock(LoggerInterface::class)
		);

		$marked = $verdicts->mark(
			available: [['action' => 'close', 'to' => 'b', 'requires' => 'App\\Guard', 'description' => 'Close it.']],
			question: new LifecycleEdgeQuestion(object: [], userId: 'jan')
		);

		self::assertTrue($marked[0]['blocked']);
		self::assertSame('Close it.', $marked[0]['description']);
	}//end testARefusalWithoutAMessageKeepsTheDescription()

	/**
	 * A guard that answers inputs replaces the edge's published inputs; undeclared fields are not offered.
	 *
	 * @return void
	 */
	public function testAGuardThatAnswersInputsReplacesThePublishedOnes(): void {
		$guard = $this->createMockForIntersectionOfInterfaces([LifecycleGuardInterface::class, LifecycleInputsInterface::class]);
		$guard->method('check')->willReturn(GuardResult::allow());
		$guard->method('inputsFor')->willReturnCallback(
			static fn (array $object, string $action, string $userId): ?array => $action === 'close'
				? [
					['field' => 'resultType', 'required' => true, 'label' => 'Result', 'options' => [['value' => 'r1', 'label' => 'Granted'], ['value' => 'r2'], ['label' => 'no value']]],
					['field' => 'secret', 'required' => true],
				]
				: null
		);
		$registry = $this->createMock(LifecycleGuardRegistryInterface::class);
		$registry->method('resolve')->willReturn($guard);

		$marked = (new LifecycleEdgeVerdicts(guards: $registry, logger: $this->createMock(LoggerInterface::class)))->mark(
			available: [
				['action' => 'close', 'to' => 'b', 'requires' => 'App\\Guard', 'inputs' => []],
				['action' => 'move', 'to' => 'c', 'requires' => 'App\\Guard', 'inputs' => [['field' => 'note', 'required' => false]]],
			],
			question: (new LifecycleEdgeQuestion(object: [], userId: 'jan'))->withDeclared(declared: ['close' => ['resultType', 'moveComment'], 'move' => ['note']])
		);

		self::assertSame(
			[['field' => 'resultType', 'required' => true, 'label' => 'Result', 'options' => [['value' => 'r1', 'label' => 'Granted'], ['value' => 'r2', 'label' => 'r2']]]],
			$marked[0]['inputs']
		);
		self::assertSame([['field' => 'note', 'required' => false]], $marked[1]['inputs']);
	}//end testAGuardThatAnswersInputsReplacesThePublishedOnes()

	/**
	 * A registry whose one guard refuses the named actions with the given messages.
	 *
	 * @param array<string, string> $refused Action => message.
	 *
	 * @return LifecycleGuardRegistryInterface
	 */
	private function registryAnswering(array $refused): LifecycleGuardRegistryInterface {
		$guard = $this->createMock(LifecycleGuardInterface::class);
		$guard->method('check')->willReturnCallback(
			function (array $object, string $action, string $userId) use ($refused): GuardResult {
				$this->asked[] = [$action, $userId];
				if (array_key_exists($action, $refused) === true) {
					return GuardResult::deny($refused[$action]);
				}

				return GuardResult::allow();
			}
		);
		$registry = $this->createMock(LifecycleGuardRegistryInterface::class);
		$registry->method('resolve')->willReturn($guard);

		return $registry;
	}//end registryAnswering()
}//end class
