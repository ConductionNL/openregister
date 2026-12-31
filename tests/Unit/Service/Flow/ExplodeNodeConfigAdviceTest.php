<?php

/**
 * An explode step that keeps the whole source record is pointed at `keep`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/flow-explode-shared-record/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowNodeCatalogueInterface;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ExplodeNode::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeConfigCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodePreflight::class)]
final class ExplodeNodeConfigAdviceTest extends TestCase {
	use FiltersFlowLevelFindings;

	/**
	 * The node under test.
	 *
	 * @var ExplodeNode
	 */
	private ExplodeNode $node;

	/**
	 * Build the node.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $t, array $p = []): string => vsprintf($t, $p)
		);
		$this->node = new ExplodeNode($l10n, $this->createMock(IURLGenerator::class));
	}//end setUp()

	/**
	 * The default keepRecord without keep gets advice; keep or keepRecord false gets none.
	 *
	 * @return void
	 */
	public function testOnlyAStepThatKeepsTheWholeRecordIsAdvised(): void {
		$advice = $this->node->configAdvice(config: ['path' => 'comments']);
		$this->assertCount(1, $advice);
		$this->assertStringContainsString('"keep"', $advice[0]);

		$this->assertSame([], $this->node->configAdvice(config: ['path' => 'comments', 'keep' => ['key']]));
		$this->assertSame([], $this->node->configAdvice(config: ['path' => 'comments', 'keepRecord' => false]));
		$this->assertCount(1, $this->node->configAdvice(config: ['path' => 'comments', 'keepRecord' => true, 'keep' => []]));
	}//end testOnlyAStepThatKeepsTheWholeRecordIsAdvised()

	/**
	 * Preflight reports the advice as a warning and never blocks on it.
	 *
	 * @return void
	 */
	public function testPreflightWarnsAndDoesNotBlock(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$registry = $this->createMock(FlowNodeCatalogueInterface::class);
		$registry->method('get')->willReturnCallback(fn (string $type): IFlowNode => $this->node);
		$preflight = new FlowNodePreflight($registry, $apps, $this->createMock(LoggerInterface::class));

		$flow = static fn (array $config): array => [
			'name'  => 'demo',
			'nodes' => [['id' => 'a', 'type' => 'openregister.explode', 'config' => $config], ['id' => 'b']],
			'edges' => [['id' => 'e1', 'from' => 'a', 'to' => 'b']],
		];

		$advised = $preflight->inspect(flow: $flow(['path' => 'comments']));
		$this->assertSame([], $advised['blocking']);
		$this->assertSame([FlowNodePreflight::REASON_CONFIG_ADVICE], array_column($this->nodeWarnings(report: $advised), 'reason'));
		$this->assertSame('a', $this->nodeWarnings(report: $advised)[0]['step']);

		$kept = $preflight->inspect(flow: $flow(['path' => 'comments', 'keep' => ['key']]));
		$this->assertSame([], $this->nodeWarnings(report: $kept));
	}//end testPreflightWarnsAndDoesNotBlock()
}//end class
