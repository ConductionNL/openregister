<?php

/**
 * The entity-read node: another app's entity state on every item, by reference.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowEntityReaders;
use OCA\OpenRegister\Service\Flow\FlowEntityReadRequest;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\Nodes\EntityReadNode;
use OCA\OpenRegister\Service\Flow\RegisterFlowEntityReadersEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class EntityReadNodeTest extends TestCase {

	private EntityReadNode $node;

	/** @var list<FlowEntityReadRequest> What the reader was asked. */
	private array $asked = [];

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $t, array $p = []): string => vsprintf($t, $p));

		$states = ['jira-cloud' => ['webhook' => ['registered' => true, 'id' => 'w-1']]];
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event) use ($states): void {
				if ($event instanceof RegisterFlowEntityReadersEvent) {
					$event->registerReader('testapp.source', function (FlowEntityReadRequest $request) use ($states): ?array {
						$this->asked[] = $request;
						return ($states[$request->reference] ?? null);
					});
				}
			}
		);

		$this->node = new EntityReadNode($l10n, $this->createMock(IURLGenerator::class), new FlowEntityReaders($events, $this->createMock(LoggerInterface::class)));
	}

	/**
	 * @param list<array<string, mixed>> $records
	 * @param array<string, mixed>       $config
	 * @param array<string, mixed>       $context
	 *
	 * @return list<array<string, mixed>>
	 */
	private function read(array $records, array $config, array $context = []): array {
		$config += ['entity' => 'testapp.source'];
		$items   = array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
		$out     = $this->node->execute(new FlowNodeCall(items: $items, config: $config, context: $context));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	public function testTheStateLandsOnTheOutputField(): void {
		$out = $this->read([['n' => 1]], ['reference' => 'jira-cloud', 'output' => 'source.state']);

		$this->assertSame([['n' => 1, 'source' => ['state' => ['webhook' => ['registered' => true, 'id' => 'w-1']]]]], $out);
	}

	public function testTheReferenceMayComeFromTheItemAndEachIsReadOnce(): void {
		$out = $this->read([['src' => 'jira-cloud'], ['src' => 'jira-cloud']], ['reference' => '{{src}}'], ['runAs' => 'sync-bot']);

		$this->assertTrue($out[1]['entity']['webhook']['registered']);
		$this->assertCount(1, $this->asked, 'the same reference is read once per step run');
		$this->assertSame('sync-bot', $this->asked[0]->actor, 'the reader learns whom the run acts as');
		$this->assertSame('testapp.source', $this->asked[0]->entityType);
	}

	public function testTheActorFallsBackToWhoTriggeredTheRun(): void {
		$this->read([['n' => 1]], ['reference' => 'jira-cloud'], ['triggeredBy' => 'admin']);

		$this->assertSame('admin', $this->asked[0]->actor);
	}

	public function testAMissingEntityIsNullByDefault(): void {
		$this->assertSame([['n' => 1, 'entity' => null]], $this->read([['n' => 1]], ['reference' => 'gone']));
	}

	public function testAMissingEntityDropsTheItemUnderSkip(): void {
		$this->assertSame([], $this->read([['n' => 1]], ['reference' => 'gone', 'onMissing' => 'skip']));
	}

	public function testAMissingEntityFailsTheStepUnderFail(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('There is no testapp.source "gone"');
		$this->read([['n' => 1]], ['reference' => 'gone', 'onMissing' => 'fail']);
	}

	public function testAReferenceThatRendersEmptyFailsTheStep(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('names no entity');
		$this->read([['n' => 1]], ['reference' => '{{src}}']);
	}

	public function testAnEntityTypeNoAppReadsFailsTheStep(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('Known types: testapp.source');
		$this->read([['n' => 1]], ['entity' => 'otherapp.thing', 'reference' => 'x']);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'no entity' => [['reference' => 'x']],
			'entity without an app' => [['entity' => 'source', 'reference' => 'x']],
			'no reference' => [['entity' => 'testapp.source']],
			'unknown policy' => [['entity' => 'testapp.source', 'reference' => 'x', 'onMissing' => 'ignore']],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAnUnrunnableConfigurationIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
	}

	public function testThePaletteOffersTheRegisteredTypesAndTheStepChangesNothing(): void {
		$entity = array_values(array_filter($this->node->configForm(), static fn (array $f): bool => $f['key'] === 'entity'))[0];

		$this->assertSame([['value' => 'testapp.source', 'label' => 'testapp.source']], $entity['options']);
		$this->assertInstanceOf(IFlowSideEffectFree::class, $this->node);
		$this->assertSame('openregister.entity-read', $this->node->getId());
		$this->assertSame('integrations', $this->node->getCategory());
	}
}
