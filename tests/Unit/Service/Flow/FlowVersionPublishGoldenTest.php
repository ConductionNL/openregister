<?php

/**
 * Characterisation of FlowVersionService::publish().
 *
 * Pins what a publish does before its constructor was bundled and its body
 * split: the previous version deprecated, the head row published with the
 * actor, the hash and the derived semantic version, the flow's head mirrored,
 * the trigger rows reindexed inside one committed transaction; and the
 * refusals: an unstorable definition refused before any transaction, a
 * failing write rolled back and rethrown, a "minor" bump over a removal refused.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowPublishOptions;
use OCA\OpenRegister\Db\FlowDefinition;
use OCA\OpenRegister\Db\FlowDefinitionMapper;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Db\FlowVersionMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunVersionPin;
use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowLifecycleGuard;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowSemanticVersion;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowVersionGraphs;
use OCA\OpenRegister\Service\Flow\FlowVersionRows;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use UnexpectedValueException;

final class FlowVersionPublishGoldenTest extends TestCase {

	/** @var array<int, FlowVersion> Version rows by number, as stored. */
	private array $rows = [];

	/** @var array<int, string> The transaction calls, in order. */
	private array $tx = [];

	/** @var FlowVersionMapper&MockObject The version rows the service and the run pin both read. */
	private FlowVersionMapper $versions;

	/** @var array<int, string> The version-row writes, 'insert' or 'update', in order. */
	private array $writes = [];

	/** @var array<int, string> The trigger reindexes, by flow uuid. */
	private array $reindexed = [];

	/** @var FlowDefinitionMapper&MockObject */
	private FlowDefinitionMapper $definitions;

	/** @var FlowMapper&MockObject */
	private FlowMapper $flows;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private function twoSteps(): array {
		return [
			'nodes' => [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => []],
				['id' => 'fetch', 'type' => 'openregister.set-fields', 'config' => ['set' => []]],
				['id' => 'done', 'type' => 'openregister.end', 'config' => []],
			],
			'edges' => [
				['id' => 'e1', 'from' => 'start', 'to' => 'done'],
				['id' => 'e2', 'from' => 'start', 'to' => 'fetch'],
				['id' => 'e3', 'from' => 'fetch', 'to' => 'done'],
			],
		];
	}

	private function oneStep(): array {
		return [
			'nodes' => [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => []],
				['id' => 'done', 'type' => 'openregister.end', 'config' => []],
			],
			'edges' => [['id' => 'e1', 'from' => 'start', 'to' => 'done']],
		];
	}

	protected function setUp(): void {
		$this->definitions = $this->createMock(FlowDefinitionMapper::class);
		$this->flows = $this->createMock(FlowMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * Version 1 published with $old (its graph stored under its hash), version 2 the draft head holding $head.
	 */
	private function flow(array $old, array $head): Flow {
		$pin = new FlowDefinitionPin($this->createMock(FlowDefinitionMapper::class), $this->createMock(LoggerInterface::class));
		$canonical = $pin->canonicalise(flow: ['nodes' => $old['nodes'], 'edges' => $old['edges'], 'limits' => [], 'executionMode' => Flow::MODE_ASYNC]);
		$stored = new FlowDefinition();
		$stored->setDefinition($canonical['json']);
		$this->definitions->method('findByHash')->willReturn($stored);
		$this->definitions->method('store')->willReturn(new FlowDefinition());

		$v1 = new FlowVersion();
		$v1->setId(1);
		$v1->setFlowUuid('flow-1');
		$v1->setVersion(1);
		$v1->setStatus(FlowVersion::STATUS_PUBLISHED);
		$v1->setSemver('1.0.0');
		$v1->setDefinitionHash($canonical['hash']);
		$this->rows = [1 => $v1];

		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes($head['nodes']);
		$flow->setEdges($head['edges']);
		$flow->setVersion(2);
		$flow->setLifecycleStatus(FlowVersion::STATUS_DRAFT);

		return $flow;
	}

	private function service(?FlowLifecycleGuard $guard = null): FlowVersionService {
		$versions = $this->createMock(FlowVersionMapper::class);
		$versions->method('findPublished')->willReturnCallback(
			function (): ?FlowVersion {
				foreach ($this->rows as $row) {
					if ($row->getStatus() === FlowVersion::STATUS_PUBLISHED) {
						return $row;
					}
				}

				return null;
			}
		);
		$versions->method('find')->willReturnCallback(fn (string $uuid, int $version): ?FlowVersion => ($this->rows[$version] ?? null));
		$versions->method('highestVersion')->willReturnCallback(fn (): int => max([0, ...array_keys($this->rows)]));
		$this->versions = $versions;
		$store = function (FlowVersion $v): FlowVersion {
			$this->rows[(int)$v->getVersion()] = $v;
			return $v;
		};
		$versions->method('insert')->willReturnCallback(function (FlowVersion $v) use ($store): FlowVersion {
			$this->writes[] = 'insert';
			return $store($v);
		});
		$versions->method('update')->willReturnCallback(function (FlowVersion $v) use ($store): FlowVersion {
			$this->writes[] = 'update';
			return $store($v);
		});

		$triggers = $this->createMock(FlowTriggerIndex::class);
		$triggers->method('reindex')->willReturnCallback(
			function (Flow $flow): int {
				$this->reindexed[] = (string)$flow->getUuid();
				return 1;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('beginTransaction')->willReturnCallback(function (): void { $this->tx[] = 'begin'; });
		$db->method('commit')->willReturnCallback(function (): void { $this->tx[] = 'commit'; });
		$db->method('rollBack')->willReturnCallback(function (): void { $this->tx[] = 'rollBack'; });

		return new FlowVersionService(
			new FlowVersionRows($versions, $this->flows, $db, $this->logger),
			new FlowVersionGraphs(new FlowDefinitionPin($this->definitions, $this->createMock(LoggerInterface::class)), ($guard ?? $this->createMock(FlowLifecycleGuard::class)), $triggers, new FlowSemanticVersion())
		);
	}

	/**
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-publishing-a-new-version-deprecates-its-predecessor
	 */
	public function testAPublishDeprecatesThePreviousAndMirrorsTheNewVersionOntoTheHead(): void {
		$flow = $this->flow(old: $this->oneStep(), head: $this->twoSteps());
		$this->flows->expects($this->once())->method('update')->with($flow)->willReturnArgument(0);

		$version = $this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));

		$this->assertSame(['begin', 'commit'], $this->tx);
		$this->assertSame(FlowVersion::STATUS_DEPRECATED, $this->rows[1]->getStatus());
		$this->assertNotNull($this->rows[1]->getDeprecatedAt());
		$this->assertSame(2, (int)$version->getVersion());
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $version->getStatus());
		$this->assertSame('alice', $version->getPublishedBy());
		$this->assertNotNull($version->getPublishedAt());
		$this->assertSame('1.1.0', $version->getSemver(), 'An added step is a minor change.');
		$this->assertSame(FlowSemanticVersion::SOURCE_DERIVED, $version->getSemverSource());
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $flow->getLifecycleStatus());
		$this->assertSame(2, (int)$flow->getVersion());
		$this->assertSame('1.1.0', $flow->getSemver());
		$this->assertSame(FlowSemanticVersion::SOURCE_DERIVED, $flow->getSemverSource());
		$this->assertSame(['flow-1'], $this->reindexed);
		$published = array_filter($this->rows, static fn (FlowVersion $row): bool => $row->getStatus() === FlowVersion::STATUS_PUBLISHED);
		$this->assertSame([2], array_keys($published), 'the flow keeps exactly one published version');
	}

	/**
	 * @spec openspec/specs/flow-definition-versioning/spec.md#scenario-creating-a-draft-leaves-the-published-version-serving
	 */
	public function testCreatingADraftLeavesThePublishedVersionServing(): void {
		$flow = $this->flow(old: $this->twoSteps(), head: $this->twoSteps());
		$flow->setVersion(1);
		$flow->setLifecycleStatus(FlowVersion::STATUS_PUBLISHED);
		$service = $this->service();

		$draft = $service->createDraft($flow);

		// The draft is a new row at version 2; the published row is never rewritten.
		$this->assertSame(2, $draft->getVersion());
		$this->assertSame(FlowVersion::STATUS_DRAFT, $draft->getStatus());
		$this->assertSame(['insert'], $this->writes);
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $this->rows[1]->getStatus());
		$this->assertSame([], $this->reindexed, 'a draft must not rewire the published version\'s triggers');
		$this->assertSame(['begin', 'commit'], $this->tx);

		// A run queued now is pinned to the published version, not the draft.
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FlowVersionMapperInterface::class)->willReturn($this->versions);
		$pinned = (new FlowRunVersionPin($container, $this->createMock(LoggerInterface::class)))->publishedVersionOf('flow-1');

		$this->assertNotNull($pinned);
		$this->assertSame(1, $pinned->getVersion());
	}

	public function testANewHeadRowIsInserted(): void {
		$flow = $this->flow(old: $this->oneStep(), head: $this->twoSteps());
		$this->flows->method('update')->willReturnArgument(0);

		$this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));

		$this->assertSame(['update', 'insert'], $this->writes, 'The previous version is deprecated in place, the head row has no id yet.');
	}

	public function testAStoredDraftRowIsPublishedInPlaceNotInsertedAgain(): void {
		$flow = $this->flow(old: $this->oneStep(), head: $this->twoSteps());
		$draft = new FlowVersion();
		$draft->setId(7);
		$draft->setFlowUuid('flow-1');
		$draft->setVersion(2);
		$draft->setStatus(FlowVersion::STATUS_DRAFT);
		$draft->setOwner('bob');
		$this->rows[2] = $draft;
		$this->flows->method('update')->willReturnArgument(0);

		$version = $this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));

		$this->assertSame(['update', 'update'], $this->writes, 'The stored draft row is updated, never inserted a second time.');
		$this->assertSame($draft, $version);
		$this->assertSame(7, $version->getId());
		$this->assertSame('bob', $version->getOwner(), 'The draft row keeps what it already carried.');
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $version->getStatus());
		$this->assertSame('alice', $version->getPublishedBy());
		$this->assertSame('1.1.0', $version->getSemver());
	}

	public function testARemovalIsAMajorVersion(): void {
		$flow = $this->flow(old: $this->twoSteps(), head: $this->oneStep());
		$this->flows->method('update')->willReturnArgument(0);

		$this->assertSame('2.0.0', $this->service()->publish($flow, new FlowPublishOptions(publishedBy: null))->getSemver());
	}

	public function testAMinorBumpOverARemovalIsRefusedAndRolledBack(): void {
		$flow = $this->flow(old: $this->twoSteps(), head: $this->oneStep());
		$this->logger->expects($this->once())->method('error');

		try {
			$this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice', bump: 'minor'));
			$this->fail('A minor bump over a removal must be refused.');
		} catch (UnexpectedValueException $refused) {
			$this->assertSame(['begin', 'rollBack'], $this->tx);
		}

		$this->assertSame(FlowVersion::STATUS_DRAFT, $flow->getLifecycleStatus());
		$this->assertSame([], $this->reindexed);
	}

	public function testAFailingWriteIsRolledBackLoggedAndRethrown(): void {
		$flow = $this->flow(old: $this->oneStep(), head: $this->twoSteps());
		$this->flows->method('update')->willThrowException(new RuntimeException('disk full'));
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('Publish failed for flow "flow-1": disk full'));

		try {
			$this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));
			$this->fail('The write failure must be rethrown.');
		} catch (RuntimeException $failure) {
			$this->assertSame('disk full', $failure->getMessage());
		}

		$this->assertSame(['begin', 'rollBack'], $this->tx);
		$this->assertSame([], $this->reindexed);
	}

	public function testAnUnstorableDefinitionIsRefusedBeforeAnyTransaction(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setNodes($this->oneStep()['nodes']);
		$flow->setEdges($this->oneStep()['edges']);
		$flow->setLifecycleStatus(FlowVersion::STATUS_DRAFT);
		$this->definitions->method('store')->willThrowException(new RuntimeException('no table'));

		try {
			$this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));
			$this->fail('An unstorable definition must be refused.');
		} catch (FlowLifecycleRefused $refused) {
			$this->assertSame(FlowLifecycleRefused::REASON_IMMUTABLE, $refused->getReason());
		}

		$this->assertSame([], $this->tx);
	}

	/**
	 * @spec openspec/specs/flow-decision-tables/spec.md#scenario-a-draft-with-an-unknown-table-reference-cannot-be-published
	 */
	public function testADraftWithAnUnknownTableReferenceIsRefusedAndStaysAsItWas(): void {
		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturn([
			'blocking' => [['reason' => FlowNodePreflight::REASON_CONFIG_REJECTED, 'step' => 'decide']],
			'warnings' => [],
		]);
		$preflight->method('describe')->willReturn('step decide: no stored table named "nope".');
		$flow = $this->flow(old: $this->oneStep(), head: [
			'nodes' => [
				['id' => 'start', 'type' => 'openregister.trigger-manual', 'config' => []],
				['id' => 'decide', 'type' => 'openregister.decision-table', 'config' => ['tableRef' => 'nope']],
			],
			'edges' => [['id' => 'e1', 'from' => 'start', 'to' => 'decide']],
		]);
		$this->flows->expects($this->never())->method('update');

		try {
			$this->service(new FlowLifecycleGuard($preflight, new NullLogger()))->publish($flow, new FlowPublishOptions(publishedBy: 'alice'));
			$this->fail('A draft with an unknown table reference was published.');
		} catch (FlowLifecycleRefused $refused) {
			$this->assertSame(FlowLifecycleRefused::REASON_BLOCKING_FINDINGS, $refused->getReason());
			$this->assertStringContainsString('decide', $refused->getMessage());
		}

		// Nothing was written: the draft head and the published version are as they were.
		$this->assertSame([], $this->tx);
		$this->assertSame([], $this->writes);
		$this->assertSame(FlowVersion::STATUS_DRAFT, $flow->getLifecycleStatus());
		$this->assertSame(2, $flow->getVersion());
		$this->assertSame('decide', $flow->getNodes()[1]['id']);
		$this->assertSame(FlowVersion::STATUS_PUBLISHED, $this->rows[1]->getStatus());
	}

	public function testTheReleaseFormOfPublishRecordsThePublisher(): void {
		$this->flows->method('update')->willReturnArgument(0);
		foreach ([
			fn (Flow $flow) => $this->service()->publish(flow: $flow, publishedBy: 'alice'),
			fn (Flow $flow) => $this->service()->publish($flow, 'alice'),
		] as $publish) {
			$version = $publish($this->flow(old: $this->oneStep(), head: $this->twoSteps()));

			$this->assertSame('alice', $version->getPublishedBy());
			$this->assertSame('1.1.0', $version->getSemver());
		}
	}

	public function testTheReleaseFormOfPublishPassesTheBump(): void {
		$flow = $this->flow(old: $this->twoSteps(), head: $this->oneStep());
		$this->logger->expects($this->once())->method('error');

		try {
			$this->service()->publish($flow, 'alice', 'minor');
			$this->fail('A minor bump over a removal must be refused in the release form too.');
		} catch (UnexpectedValueException $refused) {
			$this->assertSame(['begin', 'rollBack'], $this->tx);
		}
	}

	public function testSeparateArgumentsWinOverTheOptionsAndAPositionalNullMeansNoPublisher(): void {
		$this->flows->method('update')->willReturnArgument(0);
		$cases = [
			'bob'  => fn (Flow $flow) => $this->service()->publish($flow, new FlowPublishOptions(publishedBy: 'alice'), null, 'bob'),
			'carol' => fn (Flow $flow) => $this->service()->publish($flow, null, null, 'carol'),
			''     => fn (Flow $flow) => $this->service()->publish($flow, null),
		];
		foreach ($cases as $expected => $publish) {
			$version = $publish($this->flow(old: $this->oneStep(), head: $this->twoSteps()));

			$this->assertSame(($expected === '' ? null : (string)$expected), $version->getPublishedBy());
			$this->assertSame('1.1.0', $version->getSemver());
		}
	}
}
