<?php

/**
 * A poll that fans hundreds of records out to sub-flows, with and without run constants.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowDefinitionBuilder;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowExecution;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\FlowRunMode;
use OCA\OpenRegister\Service\Flow\FlowRunOrigin;
use OCA\OpenRegister\Service\Flow\FlowRunPass;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode;
use OCA\OpenRegister\Service\Flow\Nodes\FilterNode;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\SetFieldsNode;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerManualNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowNodesEvent;
use OCA\OpenRegister\Tests\Unit\Service\Flow\Support\HarnessNode;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use stdClass;

/**
 * The shape of an integration poll: read a settings blob and a lookup table
 * once, read a page of records, explode it and hand each record to a waited
 * sub-flow that reads the settings again in every step, and then hand all of
 * them to a second sub-flow. Every run row is encoded as JSON on insert and
 * update, as the database stores it.
 *
 * Without run constants every item carries the settings, so every child run
 * row and every item list holds a copy. With the two lookups declared as run
 * constants the items carry only their own record, and the outcome is the same.
 *
 * `OR_FLOW_MEMORY_RECORDS` sets the record count (default 100) and
 * `OR_FLOW_MEMORY_REPORT=<file>` appends the measurements to that file.
 */
final class FlowRunConstantsMemoryTest extends TestCase {
	use PublishedVersionDouble;

	/**
	 * Outcome counts per mode, as the writer saw them.
	 *
	 * @var array<string, int>
	 */
	private array $outcomes = [];

	/**
	 * JSON bytes the run rows were written with.
	 *
	 * @var array{rows: int, bytes: int, largest: int}
	 */
	private array $stored = ['rows' => 0, 'bytes' => 0, 'largest' => 0];

	/**
	 * The service under test.
	 *
	 * @var FlowRunService
	 */
	private FlowRunService $service;

	/**
	 * The flow documents, by id.
	 *
	 * @var array<string, array>
	 */
	private array $flows = [];

	/**
	 * The settings blob every run reads.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = [];

	/**
	 * Build the engine, its nodes and a run store that encodes every row.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = self::settingsBlob();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createMock(IURLGenerator::class);

		$locator = $this->createMock(FlowLocator::class);
		$locator->method('resolveFlow')->willReturnCallback(fn (string $id): ?array => ($this->flows[$id] ?? null));

		$mapper = $this->createMock(FlowRunMapper::class);
		$mapper->method('insert')->willReturnCallback(fn (FlowRun $run): FlowRun => $this->store(run: $run));
		$mapper->method('update')->willReturnCallback(fn (FlowRun $run): FlowRun => $this->store(run: $run));

		$runs = null;
		$nodes = [];
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use (&$nodes): void {
				if ($event instanceof RegisterFlowNodesEvent) {
					foreach ($nodes as $node) {
						$event->registerNode($node);
					}
				}
			}
		);

		$versions = $this->publishedVersionMapper();
		$pin = $this->pinReturning();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($versions, $pin): object {
				return match ($id) {
					FlowVersionMapperInterface::class => $versions,
					FlowDefinitionPin::class => $pin,
					default => throw new RuntimeException('not available'),
				};
			}
		);

		$registry = new FlowNodeRegistry($events, new NullLogger());
		$this->service = new FlowRunService(
			stores: new FlowRunStores(mapper: $mapper, stateMapper: $this->createMock(\OCA\OpenRegister\Db\FlowStateMapper::class)),
			walk: new FlowRunWalkServices(engine: new FlowEngine(new FlowDefinitionBuilder(), new NullLogger()), registry: $registry),
			logger: new NullLogger(),
			container: $container
		);
		$runs = $this->service;

		$nodes = [
			new TriggerManualNode($l10n, $urls),
			new ExplodeNode($l10n, $urls),
			new SetFieldsNode($l10n, $urls),
			new FilterNode($l10n, $urls),
			new SubFlowNode(new FlowExecution($locator, $runs, new NullLogger()), new FlowNodePresentation($l10n, $urls)),
			...$this->harnessNodes(),
		];
	}//end setUp()

	/**
	 * With the lookups as run constants the poll writes what it wrote with them on every item,
	 * and no run row holds the settings once per record any more.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function testRunConstantsKeepTheOutcomesAndShrinkTheRows(): void {
		$perItem = $this->measure(constants: false, mode: FlowRunMode::RUN);
		$constants = $this->measure(constants: true, mode: FlowRunMode::RUN);

		$this->assertSame($this->expectedOutcomes(), $perItem['outcomes']);
		$this->assertSame($perItem['outcomes'], $constants['outcomes'], 'the same records are created, updated and left unchanged');
		$this->assertLessThan(($perItem['largestRow'] / 5), $constants['largestRow'], 'the largest run row no longer holds the settings per record');
	}//end testRunConstantsKeepTheOutcomesAndShrinkTheRows()

	/**
	 * A dry run reads the constants as a real run does, and reaches the same outcomes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	public function testADryRunReadsTheConstantsToo(): void {
		$constants = $this->measure(constants: true, mode: FlowRunMode::DRY_RUN);

		$this->assertSame($this->expectedOutcomes(), $constants['outcomes']);
	}//end testADryRunReadsTheConstantsToo()

	/**
	 * Peak memory of one variant, measured in a process of its own.
	 *
	 * @return array<int, array{0: bool, 1: string}> Constants on or off, and the mode.
	 */
	public static function variants(): array {
		return [
			'per-item run' => [false, FlowRunMode::RUN],
			'per-item dry run' => [false, FlowRunMode::DRY_RUN],
			'constants run' => [true, FlowRunMode::RUN],
			'constants dry run' => [true, FlowRunMode::DRY_RUN],
		];
	}//end variants()

	/**
	 * The peak memory of a poll stays within a bound that grows with the records, not with the settings.
	 *
	 * Runs in its own process so the peak is this run's alone.
	 *
	 * @param bool   $constants Whether the lookups are run constants.
	 * @param string $mode      The run mode.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-constants/specs/flow-token/spec.md
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('variants')]
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testThePeakOfOneVariant(bool $constants, string $mode): void {
		$measured = $this->measure(constants: $constants, mode: $mode);

		$this->assertSame($this->expectedOutcomes(), $measured['outcomes']);
		if ($constants === true) {
			// About 100 KB per record: the record itself and what the sub-flows derive from it.
			$this->assertLessThan((self::records() * 102400 + 8388608), $measured['peakBytes']);
		}
	}//end testThePeakOfOneVariant()

	/**
	 * Run the poll and measure it.
	 *
	 * @param bool   $constants Whether the lookups are declared as run constants.
	 * @param string $mode      The run mode.
	 *
	 * @return array{outcomes: array<string, int>, peakBytes: int, storedBytes: int, largestRow: int, seedBytes: int}
	 */
	private function measure(bool $constants, string $mode): array {
		$this->flows = self::flows(constants: $constants);
		$this->outcomes = [];
		$this->stored = ['rows' => 0, 'bytes' => 0, 'largest' => 0];
		gc_collect_cycles();
		$before = memory_get_usage();
		memory_reset_peak_usage();

		$run = $this->service->queueRun(
			flowId: 'poll',
			options: new FlowRunQueueOptions(context: [FlowRunMode::CONTEXT_KEY => $mode], user: 'alice')
		);
		$run = $this->service->executePass(
			pass: new FlowRunPass(run: $run, flow: $this->flows['poll'], subject: new stdClass()),
			origin: new FlowRunOrigin()
		);

		$measured = [
			'status' => (string)$run->getStatus(),
			'error' => (string)$run->getError(),
			'outcomes' => $this->outcomes,
			'peakBytes' => (memory_get_peak_usage() - $before),
			'storedBytes' => $this->stored['bytes'],
			'largestRow' => $this->stored['largest'],
			'rows' => $this->stored['rows'],
		];
		$this->report(label: sprintf('%s %s', ($constants === true ? 'constants' : 'per-item'), $mode), measured: $measured);
		$this->assertSame(FlowRun::STATUS_COMPLETED, $measured['status'], $measured['error']);

		return $measured;
	}//end measure()

	/**
	 * Print a measurement when asked to.
	 *
	 * @param string $label    What was measured.
	 * @param array  $measured The measurement.
	 *
	 * @return void
	 */
	private function report(string $label, array $measured): void {
		$path = (string)getenv('OR_FLOW_MEMORY_REPORT');
		if ($path === '') {
			return;
		}

		file_put_contents(
			$path,
			sprintf(
				"[%s] records=%d peak=%.1f MB rows=%d stored=%.1f MB largest-row=%.1f KB outcomes=%s\n",
				$label,
				self::records(),
				($measured['peakBytes'] / 1048576),
				$measured['rows'],
				($measured['storedBytes'] / 1048576),
				($measured['largestRow'] / 1024),
				json_encode($measured['outcomes'])
			),
			FILE_APPEND
		);
	}//end report()

	/**
	 * Encode a run row as the database stores it, and count it.
	 *
	 * @param FlowRun $run The row.
	 *
	 * @return FlowRun The row.
	 */
	private function store(FlowRun $run): FlowRun {
		$encoded = json_encode(
			[
				'items' => $run->getItems(),
				'placeItems' => $run->getPlaceItems(),
				'context' => $run->getContext(),
				'log' => $run->getLog(),
			]
		);
		$size = strlen((string)$encoded);
		$this->stored['rows']++;
		$this->stored['bytes'] += $size;
		$this->stored['largest'] = max($this->stored['largest'], $size);
		if ($run->getUuid() === null) {
			$run->setUuid('run-' . $this->stored['rows']);
		}

		return $run;
	}//end store()

	/**
	 * How many records the poll reads.
	 *
	 * @return int The count.
	 */
	private static function records(): int {
		$asked = (int)getenv('OR_FLOW_MEMORY_RECORDS');
		if ($asked > 0) {
			return $asked;
		}

		return 100;
	}//end records()

	/**
	 * The outcome a record gets: every fourth is new, every fourth after that unchanged.
	 *
	 * @return array<string, int> The counts.
	 */
	private function expectedOutcomes(): array {
		$counts = ['created' => 0, 'unchanged' => 0, 'updated' => 0];
		for ($id = 1; $id <= self::records(); $id++) {
			$counts[self::outcomeOf(id: $id)]++;
		}

		return $counts;
	}//end expectedOutcomes()

	/**
	 * The outcome of one record id.
	 *
	 * @param int $id The record id.
	 *
	 * @return string The outcome.
	 */
	private static function outcomeOf(int $id): string {
		return match ($id % 4) {
			0 => 'created',
			1 => 'unchanged',
			default => 'updated',
		};
	}//end outcomeOf()

	/**
	 * A settings blob of about 120 KB: a user map, profiles and status tables.
	 *
	 * @return array<string, mixed> The settings.
	 */
	private static function settingsBlob(): array {
		$userMap = [];
		for ($i = 0; $i < 129; $i++) {
			$userMap[sprintf('5f%022d', $i)] = 'user-' . $i;
		}

		$profiles = [];
		for ($p = 0; $p < 60; $p++) {
			$profiles['profile-' . $p] = [
				'caseType' => sprintf('%08d-0000-5000-8000-%012d', $p, $p),
				'statuses' => array_map(static fn (int $s): array => ['name' => 'Status ' . $s, 'category' => 'cat-' . ($s % 3), 'target' => 'state-' . $s], range(1, 12)),
				'fields' => array_fill_keys(array_map(static fn (int $f): string => 'customfield_1' . str_pad((string)$f, 4, '0', STR_PAD_LEFT), range(1, 20)), 'property'),
			];
		}

		return [
			'projects' => ['ALPHA', 'BETA'],
			'timeZone' => 'Europe/Amsterdam',
			'userMap' => $userMap,
			'profiles' => $profiles,
			'comments' => ['enabled' => true, 'maxChars' => 1000],
			'status' => ['byName' => array_fill_keys(array_map(static fn (int $s): string => 'Status ' . $s, range(1, 80)), 'open')],
		];
	}//end settingsBlob()

	/**
	 * The step types the poll uses beside the engine's own.
	 *
	 * @return array<int, HarnessNode> The nodes.
	 */
	private function harnessNodes(): array {
		$settings = $this->settings;
		$statuses = array_map(static fn (int $s): array => ['id' => (string)$s, 'name' => 'Status ' . $s, 'category' => 'cat-' . ($s % 3)], range(1, 200));

		return [
			new HarnessNode('test.settings', static fn (array $json): array => $json + ['settings' => $settings]),
			new HarnessNode('test.statuses', static fn (array $json): array => $json + ['jiraStatuses' => array_column($statuses, 'category', 'name')]),
			new HarnessNode('test.page', static fn (array $json): array => $json + ['page' => ['results' => self::page(projects: $json['settings']['projects'])]]),
			new HarnessNode('test.facts', static fn (array $json): array => $json + ['facts' => self::facts(json: $json)]),
			new HarnessNode('test.case', static fn (array $json): array => $json + ['case' => self::caseOf(json: $json)]),
			new HarnessNode('test.write', fn (array $json): array => $json + ['written' => $this->write(json: $json)]),
			new HarnessNode('test.note', static fn (array $json): array => $json + ['note' => ['enabled' => $json['settings']['comments']['enabled']]]),
			new HarnessNode('test.relations', static fn (array $json): array => $json + ['rel' => ['candidates' => [$json['facts']['caseUuid'] ?? '']]]),
		];
	}//end harnessNodes()

	/**
	 * The page of synthetic records, about 6 KB each.
	 *
	 * @param array $projects The projects the settings name.
	 *
	 * @return array<int, array> The records.
	 */
	private static function page(array $projects): array {
		$records = [];
		for ($id = 1; $id <= self::records(); $id++) {
			$records[] = [
				'id' => (string)$id,
				'key' => $projects[($id % 2)] . '-' . $id,
				'fields' => [
					'summary' => 'Synthetic record ' . $id,
					'description' => str_repeat('Synthetic text for record ' . $id . '. ', 60),
					'status' => ['name' => 'Status ' . (($id % 80) + 1)],
					'assignee' => ['accountId' => sprintf('5f%022d', ($id % 129))],
				],
				'changelog' => ['histories' => array_map(static fn (int $h): array => ['created' => '2026-01-0' . $h, 'items' => [['field' => 'status', 'toString' => 'Status ' . $h]]], range(1, 9))],
			];
		}

		return $records;
	}//end page()

	/**
	 * What a record's facts mapping derives, reading the settings and the status table.
	 *
	 * @param array $json The item's record.
	 *
	 * @return array<string, mixed> The facts.
	 */
	private static function facts(array $json): array {
		$issue = $json['issue'];
		$status = $issue['fields']['status']['name'];

		return [
			'restricted' => false,
			'assignee' => $json['settings']['userMap'][$issue['fields']['assignee']['accountId']],
			'category' => $json['jiraStatuses'][$status],
			'caseUuid' => sprintf('00000000-0000-5000-8000-%012d', (int)$issue['id']),
		];
	}//end facts()

	/**
	 * The case a record maps to, reading a profile from the settings.
	 *
	 * @param array $json The item's record.
	 *
	 * @return array<string, mixed> The case.
	 */
	private static function caseOf(array $json): array {
		$profile = $json['settings']['profiles']['profile-' . ((int)$json['issue']['id'] % 60)];

		return [
			'title' => $json['issue']['fields']['summary'],
			'caseType' => $profile['caseType'],
			'assignee' => $json['facts']['assignee'],
			'description' => $json['issue']['fields']['description'],
		];
	}//end caseOf()

	/**
	 * Record a write's outcome.
	 *
	 * @param array $json The item's record.
	 *
	 * @return array<string, string> What the write reports.
	 */
	private function write(array $json): array {
		$outcome = self::outcomeOf(id: (int)$json['issue']['id']);
		$this->outcomes[$outcome] = (($this->outcomes[$outcome] ?? 0) + 1);
		ksort($this->outcomes);

		return ['outcome' => $outcome, 'uuid' => $json['facts']['caseUuid']];
	}//end write()

	/**
	 * The poll and its three sub-flows.
	 *
	 * @param bool $constants Whether the lookups are declared as run constants.
	 *
	 * @return array<string, array> The flow documents by id.
	 */
	private static function flows(bool $constants): array {
		$settings = ['id' => 'settings', 'type' => 'test.settings'];
		$statuses = ['id' => 'statuses', 'type' => 'test.statuses'];
		if ($constants === true) {
			$settings['runConstants'] = ['settings'];
			$statuses['runConstants'] = ['jiraStatuses'];
		}

		return [
			'poll' => self::chain(
				id: 'poll',
				nodes: [
					['id' => 'trigger', 'type' => 'openregister.trigger-manual', 'config' => []],
					$settings,
					$statuses,
					['id' => 'read', 'type' => 'test.page'],
					['id' => 'issues', 'type' => 'openregister.explode', 'config' => ['path' => 'page.results', 'as' => 'issue', 'keepRecord' => true]],
					['id' => 'tidy', 'type' => 'openregister.set-fields', 'config' => ['remove' => ['page']]],
					['id' => 'upsert', 'type' => 'openregister.sub-flow', 'config' => ['flow' => 'upsert', 'fanOut' => true, 'keepItems' => true, 'wait' => true]],
					['id' => 'relations', 'type' => 'openregister.sub-flow', 'config' => ['flow' => 'relations', 'fanOut' => false, 'wait' => true]],
				]
			),
			'upsert' => self::chain(
				id: 'upsert',
				nodes: [
					['id' => 'trigger', 'type' => 'openregister.trigger-manual', 'config' => []],
					['id' => 'facts', 'type' => 'test.facts'],
					['id' => 'readable', 'type' => 'openregister.filter', 'config' => ['condition' => ['===' => [['var' => 'json.facts.restricted'], false]]]],
					['id' => 'case-map', 'type' => 'test.case'],
					['id' => 'case-write', 'type' => 'test.write'],
					['id' => 'children', 'type' => 'openregister.sub-flow', 'config' => ['flow' => 'children', 'fanOut' => false, 'wait' => true]],
				]
			),
			'children' => self::chain(
				id: 'children',
				nodes: [
					['id' => 'trigger', 'type' => 'openregister.trigger-manual', 'config' => []],
					['id' => 'comments-enabled', 'type' => 'openregister.filter', 'config' => ['condition' => ['!=' => [['var' => 'json.settings.comments.enabled'], false]]]],
					['id' => 'note', 'type' => 'test.note'],
				]
			),
			'relations' => self::chain(
				id: 'relations',
				nodes: [
					['id' => 'trigger', 'type' => 'openregister.trigger-manual', 'config' => []],
					['id' => 'candidates', 'type' => 'test.relations'],
				]
			),
		];
	}//end flows()

	/**
	 * A flow whose nodes run one after the other, the last one its exit.
	 *
	 * @param string $id    The flow id.
	 * @param array  $nodes The nodes, in order.
	 *
	 * @return array The flow document.
	 */
	private static function chain(string $id, array $nodes): array {
		$edges = [];
		for ($i = 1; $i < count($nodes); $i++) {
			$edges[] = ['id' => $nodes[($i - 1)]['id'] . '-' . $nodes[$i]['id'], 'from' => $nodes[($i - 1)]['id'], 'to' => $nodes[$i]['id']];
		}

		$nodes[(count($nodes) - 1)]['exit'] = true;

		return ['id' => $id, 'nodes' => $nodes, 'edges' => $edges];
	}//end chain()
}//end class
