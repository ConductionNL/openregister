<?php

/**
 * Golden test for the published version a new run is pinned to.
 *
 * Every resolution and refusal path of FlowRunVersionPin, with the calls it
 * makes, replayed against a recording. Record with UPDATE_GOLDEN=1.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowRunVersionPin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Throwable;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunVersionPin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEnd::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDeadEndVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowVersion::class)]
class FlowRunVersionPinGoldenTest extends TestCase {
	private const FIXTURE = __DIR__ . '/fixtures/flow-run-version-pin-golden.json';

	/** @var list<array<string, mixed>> */
	private array $calls = [];

	/** @var array<string, mixed>|null */
	private static ?array $golden = null;

	/** @var array<string, mixed> */
	private static array $recorded = [];

	/**
	 * Dispatch situations.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function cases(): array {
		$deadEnd = ['warnings' => [
			['reason' => 'node-dead-end', 'step' => 'b'],
			['reason' => 'other', 'step' => 'c'],
			['reason' => 'node-dead-end'],
			['step' => 'd'],
		]];
		$base = ['trigger' => 'manual', 'version' => true, 'graph' => ['nodes' => [['id' => 'a']], 'edges' => [['from' => 'a']]], 'flow' => 'ok', 'findings' => ['warnings' => []]];
		$cases = [
			'version mapper unresolvable' => ['versionMapper' => 'throw'],
			'version mapper unresolvable, test run' => ['versionMapper' => 'throw', 'trigger' => 'test'],
			'version mapper of the wrong type' => ['versionMapper' => 'wrong'],
			'reading the published version fails' => ['findPublished' => 'throw'],
			'nothing published, test run' => ['version' => false, 'trigger' => 'test'],
			'nothing published, manual' => ['version' => false],
			'nothing published, schedule' => ['version' => false, 'trigger' => 'schedule'],
			'definition unreadable' => ['graph' => 'throw'],
			'definition missing' => ['graph' => null],
			'flow mapper unresolvable' => ['flowMapper' => 'throw'],
			'preflight unresolvable' => ['preflight' => 'throw'],
			'flow not found' => ['flow' => 'throw'],
			'sound, flow ok' => [],
			'sound, flow in error is cleared' => ['flow' => 'error'],
			'sound, flow with no status' => ['flow' => null],
			'sound, findings without warnings' => ['findings' => []],
			'sound, graph without nodes or edges' => ['graph' => ['other' => 1]],
			'dead end' => ['findings' => $deadEnd],
			'dead end, flow already in error' => ['findings' => $deadEnd, 'flow' => 'error'],
			'dead end, test run of a published flow' => ['findings' => $deadEnd, 'trigger' => 'test'],
			'dead end, test run of an unpublished draft' => ['findings' => $deadEnd, 'trigger' => 'test', 'version' => false],
			'nothing published, test run, flow not found' => ['version' => false, 'trigger' => 'test', 'flow' => 'throw'],
		];

		return array_map(static fn (array $case): array => [$case + $base], $cases);
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	#[DataProvider('cases')]
	public function testDispatchMatchesTheRecording(array $case): void {
		$pin = new FlowRunVersionPin($this->container(case: $case), $this->logger());
		try {
			$version = $pin->requirePublishedAndSound(flowId: 'flow-1', trigger: $case['trigger']);
			$outcome = ['version' => $version?->getVersion()];
		} catch (Throwable $e) {
			$outcome = ['thrown' => get_class($e), 'message' => $e->getMessage()];
		}

		$this->compare(actual: ['outcome' => $outcome, 'calls' => $this->calls]);
	}

	/**
	 * The editor's Run on a dead-ended draft is refused, naming the sink, and
	 * the flow is put in error; a sound draft still runs unpinned.
	 */
	public function testATestRunOfADeadEndedDraftIsRefused(): void {
		$deadEnd = ['warnings' => [['reason' => 'node-dead-end', 'step' => 'review']]];
		$case = ['trigger' => 'test', 'version' => false, 'flow' => 'ok', 'findings' => $deadEnd, 'graph' => ['nodes' => [['id' => 'start'], ['id' => 'review']], 'edges' => [['from' => 'start', 'to' => 'review']]]];
		$pin = new FlowRunVersionPin($this->container(case: $case), $this->logger());
		try {
			$pin->requirePublishedAndSound(flowId: 'flow-1', trigger: 'test');
			$this->fail('a dead-ended draft was allowed to run');
		} catch (\OCA\OpenRegister\Service\Flow\FlowDeadEnd $e) {
			$this->assertStringContainsString('review', $e->getMessage());
		}

		$inspected = array_values(array_filter($this->calls, static fn (array $c): bool => isset($c['preflight.inspect'])));
		$this->assertSame($case['graph'], $inspected[0]['preflight.inspect'], 'the draft head is what is judged');
		$updates = array_values(array_filter($this->calls, static fn (array $c): bool => isset($c['flows.update'])));
		$this->assertSame('error', $updates[0]['flows.update']['status']);
		$this->assertStringContainsString('review', (string)$updates[0]['flows.update']['message']);

		$this->calls = [];
		$sound = new FlowRunVersionPin($this->container(case: ['findings' => ['warnings' => []]] + $case), $this->logger());
		$this->assertNull($sound->requirePublishedAndSound(flowId: 'flow-1', trigger: 'test'));
	}

	/**
	 * Published version 2 is fully wired while the editable head (draft 3) has
	 * a node with no outgoing edge: a trigger's run is accepted and pinned to
	 * version 2, because the refusal judges the graph the run will execute.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-the-dead-end-refusal-judges-the-pinned-version
	 */
	public function testTheDeadEndRefusalJudgesThePinnedVersion(): void {
		$published = ['nodes' => [['id' => 'start'], ['id' => 'done', 'end' => true]], 'edges' => [['from' => 'start', 'to' => 'done']]];
		$draft = ['nodes' => [['id' => 'start'], ['id' => 'review'], ['id' => 'done', 'end' => true]], 'edges' => [['from' => 'start', 'to' => 'review']]];
		$case = ['trigger' => 'object.created', 'version' => true, 'versionNumber' => 2, 'flow' => 'ok', 'findings' => 'by-graph', 'graph' => $published, 'draft' => $draft];

		$version = (new FlowRunVersionPin($this->container(case: $case), $this->logger()))
			->requirePublishedAndSound(flowId: 'flow-1', trigger: 'object.created');

		$this->assertNotNull($version);
		$this->assertSame(2, $version->getVersion());
		$inspected = array_values(array_filter($this->calls, static fn (array $c): bool => isset($c['preflight.inspect'])));
		$this->assertCount(1, $inspected);
		$this->assertSame($published, $inspected[0]['preflight.inspect'], 'the pinned version is judged, not the draft head');
		$updates = array_values(array_filter($this->calls, static fn (array $c): bool => isset($c['flows.update'])));
		$this->assertSame([], array_filter($updates, static fn (array $u): bool => $u['flows.update']['status'] === 'error'), 'the flow is not put in error');

		// The same draft head behind a test run (unpinned) is refused: the check is real.
		$this->calls = [];
		$this->expectException(\OCA\OpenRegister\Service\Flow\FlowDeadEnd::class);
		(new FlowRunVersionPin($this->container(case: ['version' => false, 'graph' => $draft] + $case), $this->logger()))
			->requirePublishedAndSound(flowId: 'flow-1', trigger: 'test');
	}

	/**
	 * The graph of a version, and of none.
	 */
	public function testGraphOfMatchesTheRecording(): void {
		$pin = new FlowRunVersionPin($this->container(case: ['graph' => ['nodes' => []]]), $this->logger());
		$actual = ['none' => $pin->graphOf(version: null), 'one' => $pin->graphOf(version: $this->version())];
		$this->compare(actual: ['outcome' => $actual, 'calls' => $this->calls]);
	}

	/**
	 * Compare with, or record into, the golden file.
	 *
	 * @param array<string, mixed> $actual The observed behaviour.
	 */
	private function compare(array $actual): void {
		$name = $this->name() . ' ' . (string)$this->dataName();
		$actual = json_decode((string)json_encode($actual), true);
		if (getenv('UPDATE_GOLDEN') === '1') {
			self::$recorded[$name] = $actual;
			file_put_contents(self::FIXTURE, json_encode(self::$recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->assertTrue(true);
			return;
		}

		self::$golden ??= json_decode((string)file_get_contents(self::FIXTURE), true);
		$this->assertArrayHasKey($name, self::$golden);
		$this->assertSame(self::$golden[$name], $actual);
	}

	private function version(int $number = 3): FlowVersion {
		$version = new FlowVersion();
		$version->setFlowUuid('flow-1');
		$version->setVersion($number);
		$version->setDefinitionHash('hash-3');
		return $version;
	}

	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['error', 'warning', 'info', 'debug', 'notice'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message, array $context = []) use ($level): void {
				unset($context['file'], $context['line']);
				$this->calls[] = ['log.' . $level => $message, 'context' => $context];
			});
		}

		return $logger;
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	private function container(array $case): ContainerInterface {
		$services = [
			\OCA\OpenRegister\Db\FlowVersionMapperInterface::class => fn () => $this->versionMapper(case: $case),
			FlowDefinitionPin::class => fn () => $this->definitions(case: $case),
			\OCA\OpenRegister\Db\FlowMapperInterface::class => fn () => $this->flows(case: $case),
			'OCA\OpenRegister\Service\Flow\FlowNodePreflight' => fn () => $this->preflight(case: $case),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id) use ($services, $case): mixed {
			$this->calls[] = ['container.get' => $id];
			$key = ['FlowVersionMapperInterface' => 'versionMapper', 'FlowMapperInterface' => 'flowMapper', 'FlowNodePreflight' => 'preflight'][substr($id, (int)strrpos($id, '\\') + 1)] ?? null;
			if ($key !== null && ($case[$key] ?? null) === 'throw') {
				throw new RuntimeException('no ' . $id);
			}

			if ($key === 'versionMapper' && ($case[$key] ?? null) === 'wrong') {
				return new stdClass();
			}

			return $services[$id]();
		});
		return $container;
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	private function versionMapper(array $case): FlowVersionMapper {
		$mapper = $this->createMock(FlowVersionMapper::class);
		$mapper->method('findPublished')->willReturnCallback(function (string $flowUuid) use ($case): ?FlowVersion {
			$this->calls[] = ['versions.findPublished' => $flowUuid];
			if (($case['findPublished'] ?? null) === 'throw') {
				throw new RuntimeException('database gone');
			}

			return ($case['version'] ?? false) === true ? $this->version(number: ($case['versionNumber'] ?? 3)) : null;
		});
		return $mapper;
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	private function definitions(array $case): FlowDefinitionPin {
		$pin = $this->createMock(FlowDefinitionPin::class);
		$pin->method('graphFor')->willReturnCallback(function (?string $hash) use ($case): ?array {
			$this->calls[] = ['definitions.graphFor' => $hash];
			if (($case['graph'] ?? null) === 'throw') {
				throw new RuntimeException('definition unreadable');
			}

			return $case['graph'];
		});
		return $pin;
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	private function flows(array $case): FlowMapper {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(function (string $uuid) use ($case): Flow {
			$this->calls[] = ['flows.findByUuid' => $uuid];
			if ($case['flow'] === 'throw') {
				throw new RuntimeException('no flow');
			}

			$flow = new Flow();
			$flow->setStatus($case['flow']);
			$flow->setStatusMessage('earlier message');
			$head = ($case['draft'] ?? $case['graph']);
			if (is_array($head)) {
				$flow->setNodes($head['nodes'] ?? null);
				$flow->setEdges($head['edges'] ?? null);
			}

			return $flow;
		});
		$mapper->method('update')->willReturnCallback(function (Flow $flow): Flow {
			$this->calls[] = ['flows.update' => ['status' => $flow->getStatus(), 'message' => $flow->getStatusMessage()]];
			return $flow;
		});
		return $mapper;
	}

	/**
	 * @param array<string, mixed> $case The situation.
	 */
	private function preflight(array $case): FlowNodePreflight {
		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturnCallback(function (array $flow) use ($case): array {
			$this->calls[] = ['preflight.inspect' => $flow];
			if ($case['findings'] !== 'by-graph') {
				return $case['findings'];
			}

			// Judge the graph it is handed: a node with no outgoing edge that does not end the flow is a dead end.
			$from = array_column((array)($flow['edges'] ?? []), 'from');
			$warnings = [];
			foreach ((array)($flow['nodes'] ?? []) as $node) {
				if (in_array($node['id'], $from, true) === false && ($node['end'] ?? false) !== true) {
					$warnings[] = ['reason' => 'node-dead-end', 'step' => $node['id']];
				}
			}

			return ['warnings' => $warnings];
		});
		return $preflight;
	}
}
