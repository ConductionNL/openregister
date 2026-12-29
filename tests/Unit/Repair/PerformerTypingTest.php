<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Repair\PerformerTyping;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalKindsInterface;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Bare performer names in flow steps become typed principal references.
 *
 * A candidateUsers entry is a user, candidateGroups and candidateRole a group by implication;
 * assignee and routingFallback are typed by what answers to the name, and left as they are
 * (with a warning) when nothing or more than one kind does.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Repair\PerformerTyping::class)]
#[UsesClass(\OCA\OpenRegister\Repair\PerformerField::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
class PerformerTypingTest extends TestCase {

	/**
	 * Flows the mapper was asked to update.
	 *
	 * @var array<int, Flow>
	 */
	private array $updated = [];

	public function testImpliedFieldsAreTypedWithoutAsking(): void {
		$typing = $this->typing([]);
		$config = ['candidateUsers' => ['alice', 'bob'], 'candidateGroups' => 'staff', 'candidateRole' => 'clerks'];
		$flow   = $this->flow([['id' => 's1', 'config' => $config]]);

		$typing->typeFlow($flow);

		$this->assertSame(
			[
				'candidateUsers'  => [['type' => 'user', 'id' => 'alice'], ['type' => 'user', 'id' => 'bob']],
				'candidateGroups' => ['type' => 'group', 'id' => 'staff'],
				'candidateRole'   => ['type' => 'group', 'id' => 'clerks'],
			],
			$flow->getNodes()[0]['config']
		);
		$this->assertSame(4, $typing->rewritten());
		$this->assertSame([$flow], $this->updated);
	}

	public function testAssigneeIsTypedByTheOneKindThatAnswers(): void {
		$typing = $this->typing(['anna' => ['user'], 'desk' => ['group']]);
		$flow   = $this->flow([['id' => 's1', 'config' => ['assignee' => 'anna', 'routingFallback' => 'desk']]]);

		$typing->typeFlow($flow);

		$this->assertSame(['type' => 'user', 'id' => 'anna'], $flow->getNodes()[0]['config']['assignee']);
		$this->assertSame(['type' => 'group', 'id' => 'desk'], $flow->getNodes()[0]['config']['routingFallback']);
		$this->assertSame(2, $typing->rewritten());
	}

	public function testAmbiguousAndUnresolvableNamesAreLeftAndReported(): void {
		$typing = $this->typing(['both' => ['user', 'group'], 'nobody' => []]);
		$flow   = $this->flow([['id' => 's1', 'config' => ['assignee' => 'both', 'routingFallback' => 'nobody']]], 'flow-9');

		$typing->typeFlow($flow);

		$this->assertSame([], $this->updated);
		$this->assertSame(0, $typing->rewritten());
		$warnings = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});
		$typing->report($output);
		$this->assertSame(
			[
				'AMBIGUOUS, left as it is: "both" at flow-9 step "s1" field "assignee" names a user and a group'
				. '. Today both may answer, so choosing one would silently narrow who can. Set the type by hand.',
				'UNRESOLVABLE, left as it is: "nobody" at flow-9 step "s1" field "routingFallback"'
				. '. Nothing on this instance answers to that name; the flow was already broken before this step ran.',
			],
			$warnings
		);
	}

	public function testTypedEntriesTemplatesAndOtherFieldsAreKept(): void {
		$typing = $this->typing([]);
		$config = [
			'candidateUsers' => [['type' => 'user', 'id' => 'alice'], '{{ case.owner }}'],
			'title'          => 'Review',
		];
		$flow   = $this->flow([['id' => 's1', 'config' => $config]]);

		$typing->typeFlow($flow);

		$this->assertSame([], $this->updated);
		$this->assertSame($config, $flow->getNodes()[0]['config']);
	}

	public function testOnlyChangedEntriesCountAndBlanksInAListAreDropped(): void {
		$typing = $this->typing([]);
		$flow   = $this->flow([['id' => 's1', 'config' => ['candidateUsers' => [['type' => 'user', 'id' => 'a'], '  ', ' bob ']]]]);

		$typing->typeFlow($flow);

		$this->assertSame(
			[['type' => 'user', 'id' => 'a'], ['type' => 'user', 'id' => 'bob']],
			$flow->getNodes()[0]['config']['candidateUsers']
		);
		$this->assertSame(1, $typing->rewritten());
	}

	public function testABlankBesideTypedEntriesAloneDoesNotRewriteTheFlow(): void {
		$typing = $this->typing([]);
		$config = ['candidateUsers' => [['type' => 'user', 'id' => 'a'], '  ']];
		$flow   = $this->flow([['id' => 's1', 'config' => $config]]);

		$typing->typeFlow($flow);

		$this->assertSame([], $this->updated);
		$this->assertSame($config, $flow->getNodes()[0]['config']);
	}

	public function testStepsWithoutConfigAndEmptyFlowsAreSkipped(): void {
		$typing = $this->typing([]);
		$empty  = $this->flow([]);
		$bare   = $this->flow(['not a step', ['id' => 's1'], ['id' => 's2', 'config' => 'x'], ['id' => 's3', 'config' => ['candidateUsers' => '']]]);

		$typing->typeFlow($empty);
		$typing->typeFlow($bare);

		$this->assertSame([], $this->updated);
		$this->assertSame(0, $typing->rewritten());
	}

	public function testRewrittenAddsUpAcrossFlowsAndAStepWithoutIdIsNamedWithAQuestionMark(): void {
		$typing = $this->typing(['x' => []]);
		$typing->typeFlow($this->flow([['id' => 's1', 'config' => ['candidateGroups' => ['a', 'b']]]]));
		$typing->typeFlow($this->flow([['config' => ['candidateRole' => 'c', 'assignee' => 'x']]], 'flow-2'));

		$this->assertSame(3, $typing->rewritten());
		$this->assertCount(2, $this->updated);
		$warnings = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(static function (string $line) use (&$warnings): void {
			$warnings[] = $line;
		});
		$typing->report($output);
		$this->assertStringStartsWith('UNRESOLVABLE, left as it is: "x" at flow-2 step "?" field "assignee"', $warnings[0]);
	}

	/**
	 * The typing over a kinds double answering from a fixed map.
	 *
	 * @param array<string, array<int, string>> $kinds Kinds answering to each name.
	 *
	 * @return PerformerTyping The typing.
	 */
	private function typing(array $kinds): PerformerTyping {
		$mapper = $this->createMock(FlowMapperInterface::class);
		$mapper->method('update')->willReturnCallback(function (Flow $flow) {
			$this->updated[] = $flow;
			return $flow;
		});
		$principals = $this->createMock(PrincipalKindsInterface::class);
		$principals->method('kindsAnsweringTo')->willReturnCallback(static fn (string $name): array => ($kinds[$name] ?? []));

		return new PerformerTyping($mapper, $principals);
	}

	/**
	 * A flow with the given steps.
	 *
	 * @param array<int, mixed> $nodes The steps.
	 * @param string            $uuid  The flow uuid.
	 *
	 * @return Flow The flow.
	 */
	private function flow(array $nodes, string $uuid = 'flow-1'): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setNodes($nodes);
		return $flow;
	}
}
