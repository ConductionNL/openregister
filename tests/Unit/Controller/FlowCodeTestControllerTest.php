<?php

/**
 * POST /api/flow-code/test: a code step tried on sample items, through the real code node validation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-maker-tries-a-code-step-on-sample-items
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowCodeTestController;
use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunAnswer;
use OCA\OpenRegister\Service\Flow\CodeRunFailedException;
use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNode;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\FlowCodeTestController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\CodeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\CodeRunLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\CodeRunAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\CodeNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\CodeRunFailedException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowCodeTestControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private CodeRunnerClientInterface&MockObject $runner;

	private FlowAccessInterface&MockObject $access;

	/**
	 * The posted body.
	 *
	 * @var array<string, mixed>
	 */
	private array $body = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => array_key_exists($key, $this->body) === true ? $this->body[$key] : $default
		);
		$this->runner = $this->createMock(CodeRunnerClientInterface::class);
		$this->access = $this->createMock(FlowAccessInterface::class);
	}

	/**
	 * The controller over the real code node.
	 *
	 * @param bool|null $holdsCode Whether the caller holds flow.code; null for no session.
	 */
	private function controller(?bool $holdsCode = true): FlowCodeTestController {
		$user = null;
		if ($holdsCode !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('maker');
		}

		$this->access->method('currentUser')->willReturn($user);
		$this->access->method('may')->willReturnCallback(static fn (IUser $u, string $right): bool => $right !== 'flow.code' || $holdsCode === true);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);
		$node = new CodeNode($l10n, $this->createMock(IURLGenerator::class), $this->runner, $appConfig);

		return new FlowCodeTestController($this->request, $this->access, $node, $this->runner);
	}

	public function testRunsTheCodeOnTheSampleItemsAndReturnsWhatItMadeOfThem(): void {
		$this->body = [
			'source'    => 'return { ...item, postcode: item.postcode.toUpperCase() };',
			'mode'      => 'perItem',
			'timeoutMs' => 10000,
			'items'     => [['postcode' => '1234ab']],
		];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->once())->method('run')->with(
			$this->callback(
				static fn (CodeRun $run): bool => $run->items === [['json' => ['postcode' => '1234ab']]]
					&& $run->mode === 'perItem'
					&& $run->limits->timeoutMs === 10000
					&& $run->limits->egress === []
			)
		)->willReturn(new CodeRunAnswer(items: [['json' => ['postcode' => '1234AB']]], logs: ['ran'], durationMs: 7));

		$response = $this->controller()->test();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['items' => [['postcode' => '1234AB']], 'logs' => ['ran'], 'durationMs' => 7], $response->getData());
	}

	public function testAnOutputItemWithoutAJsonEnvelopeIsReturnedAsIs(): void {
		$this->body = ['source' => 'return item;', 'items' => [['a' => 1]]];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->method('run')->willReturn(
			new CodeRunAnswer(items: [['json' => ['a' => 1]], ['bare' => true], ['json' => 'not-an-object']], logs: [], durationMs: 1)
		);

		$response = $this->controller()->test();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['a' => 1], ['bare' => true], ['json' => 'not-an-object']], $response->getData()['items']);
	}

	public function testARefusedCallerNeverReachesTheRunner(): void {
		$this->body = ['source' => 'return item;', 'items' => 'not-a-list'];
		$this->runner->expects($this->never())->method('isAvailable');
		$this->runner->expects($this->never())->method('run');

		$response = $this->controller(holdsCode: false)->test();

		$this->assertSame(403, $response->getStatus());
	}

	public function testACallerWithoutFlowCodeIsRefused(): void {
		$this->body = ['source' => 'return item;', 'items' => []];
		$this->runner->expects($this->never())->method('run');

		$response = $this->controller(holdsCode: false)->test();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('flow.code', $response->getData()['right']);
	}

	public function testWithoutASessionTheAnswerIs401(): void {
		$this->runner->expects($this->never())->method('run');

		$this->assertSame(401, $this->controller(holdsCode: null)->test()->getStatus());
	}

	public function testWithoutTheRunnerTheAnswerNamesIt(): void {
		$this->body = ['source' => 'return item;', 'items' => []];
		$this->runner->method('isAvailable')->willReturn(false);
		$this->runner->expects($this->never())->method('run');

		$response = $this->controller()->test();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('flow-code-runner', $response->getData()['app']);
	}

	public function testEmptyCodeIsRefusedByTheNodesOwnValidation(): void {
		$this->body = ['source' => '  ', 'items' => [['a' => 1]]];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->never())->method('run');

		$response = $this->controller()->test();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('A code step needs source code.', $response->getData()['error']);
	}

	public function testATimeoutAboveTheCeilingIsRefused(): void {
		$this->body = ['source' => 'return item;', 'timeoutMs' => 600000, 'items' => []];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->never())->method('run');

		$this->assertSame(400, $this->controller()->test()->getStatus());
	}

	public function testExactlyTheMaximumNumberOfItemsIsAccepted(): void {
		$items      = array_fill(0, FlowCodeTestController::MAX_ITEMS, ['a' => 1]);
		$this->body = ['source' => 'return item;', 'items' => $items];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->once())->method('run')->with(
			$this->callback(static fn (CodeRun $run): bool => count($run->items) === FlowCodeTestController::MAX_ITEMS)
		)->willReturn(new CodeRunAnswer(items: [], logs: [], durationMs: 1));

		$this->assertSame(200, $this->controller()->test()->getStatus());
	}

	public function testAnEmptyObjectIsAUsableSampleItem(): void {
		$this->body = ['source' => 'return item;', 'items' => [[]]];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->once())->method('run')->with(
			$this->callback(static fn (CodeRun $run): bool => $run->items === [['json' => []]])
		)->willReturn(new CodeRunAnswer(items: [], logs: [], durationMs: 1));

		$this->assertSame(200, $this->controller()->test()->getStatus());
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unusableItems(): array {
		return [
			'not a list'      => [['a' => ['x' => 1]]],
			'a scalar item'   => [[1]],
			'a list as item'  => [[[1, 2]]],
			'too many items'  => [array_fill(0, FlowCodeTestController::MAX_ITEMS + 1, ['a' => 1])],
			'a string'        => ['items'],
		];
	}

	#[DataProvider('unusableItems')]
	public function testUnusableSampleItemsAreRefused(mixed $items): void {
		$this->body = ['source' => 'return item;', 'items' => $items];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->expects($this->never())->method('run');

		$this->assertSame(400, $this->controller()->test()->getStatus());
	}

	public function testFailingCodeAnswers422WithTheRunnersLogs(): void {
		$this->body = ['source' => 'throw new Error("boom")', 'items' => [['a' => 1]]];
		$this->runner->method('isAvailable')->willReturn(true);
		$this->runner->method('run')->willThrowException(CodeRunFailedException::withLogs('boom', ['before boom']));

		$response = $this->controller()->test();

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['error' => 'boom', 'logs' => ['before boom']], $response->getData());
	}
}
