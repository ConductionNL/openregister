<?php

/**
 * The anti-join node: unmatched, matched and marked left items.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowSideEffectFree;
use OCA\OpenRegister\Service\Flow\Nodes\AntiJoinNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-item-aggregation/spec.md
 */
class AntiJoinNodeTest extends TestCase {

	private AntiJoinNode $node;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $t, array $p = []): string => vsprintf($t, $p)
		);
		$this->node = new AntiJoinNode($l10n, $this->createMock(IURLGenerator::class));
	}

	/**
	 * A register side and a source side, as two merged branches deliver them.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function items(): array {
		$records = [
			['side' => 'register', 'externalId' => 'A-1', 'uuid' => 'u-1'],
			['side' => 'register', 'externalId' => 'A-2', 'uuid' => 'u-2'],
			['side' => 'source', 'key' => 'A-1'],
			['side' => 'register', 'externalId' => 'A-3', 'uuid' => 'u-3'],
			['side' => 'register', 'uuid' => 'u-4'],
			['side' => 'source', 'key' => 'A-3'],
			['side' => 'source', 'key' => 'A-9'],
		];

		return array_map(static fn (array $r): array => FlowItems::item(json: $r), $records);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function join(array $config): array {
		$config += ['sideField' => 'side', 'rightValue' => 'source', 'leftKey' => 'externalId', 'rightKey' => 'key'];
		$out     = $this->node->execute(new FlowNodeCall(items: self::items(), config: $config, context: []));

		return array_map(static fn (array $i): array => $i[FlowItems::JSON], $out);
	}

	public function testRecordsTheSourceNoLongerHasAreFound(): void {
		$this->assertSame(['u-2', 'u-4'], array_column($this->join([]), 'uuid'));
	}

	public function testMatchedEmitsTheLeftItemsWithAMatch(): void {
		$this->assertSame(['u-1', 'u-3'], array_column($this->join(['emit' => 'matched']), 'uuid'));
	}

	public function testAllMarksEveryLeftItem(): void {
		$out = $this->join(['emit' => 'all', 'matchedField' => 'inSource']);

		$this->assertSame(['u-1' => true, 'u-2' => false, 'u-3' => true, 'u-4' => false], array_column($out, 'inSource', 'uuid'));
	}

	public function testTheRightKeyDefaultsToTheLeftKey(): void {
		$items = array_map(
			static fn (array $r): array => FlowItems::item(json: $r),
			[['s' => 'l', 'id' => 1], ['s' => 'l', 'id' => 2], ['s' => 'r', 'id' => '1']]
		);
		$out = $this->node->execute(new FlowNodeCall(items: $items, config: ['sideField' => 's', 'rightValue' => 'r', 'leftKey' => 'id']));

		$this->assertSame([2], array_map(static fn (array $i): mixed => $i[FlowItems::JSON]['id'], $out));
	}

	public function testTheNodeIsSideEffectFree(): void {
		$this->assertInstanceOf(IFlowSideEffectFree::class, $this->node);
		$this->assertSame('openregister.anti-join', $this->node->getId());
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function refusedConfigs(): array {
		return [
			'no right value' => [['sideField' => 's', 'leftKey' => 'id']],
			'no left key' => [['sideField' => 's', 'rightValue' => 'r']],
			'unknown emit' => [['sideField' => 's', 'rightValue' => 'r', 'leftKey' => 'id', 'emit' => 'right']],
			'refuseEmptyRight as text' => [['sideField' => 's', 'rightValue' => 'r', 'leftKey' => 'id', 'refuseEmptyRight' => 'yes']],
		];
	}

	#[DataProvider('refusedConfigs')]
	public function testAStepThatCannotTellTheSidesApartIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
	}

	/**
	 * Only left items: what a reconcile sees when the source read returned nothing.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function leftOnly(): array {
		return array_map(
			static fn (array $r): array => FlowItems::item(json: $r),
			[['side' => 'register', 'externalId' => 'A-1'], ['side' => 'register', 'externalId' => 'A-2']]
		);
	}

	public function testAnEmptyRightSideFailsTheStepWhenRefused(): void {
		$config = ['sideField' => 'side', 'rightValue' => 'source', 'leftKey' => 'externalId', 'refuseEmptyRight' => true];

		try {
			$this->node->execute(new FlowNodeCall(items: self::leftOnly(), config: $config, context: []));
			$this->fail('An empty right side must fail the step when refuseEmptyRight is true.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('refused to run', $e->getMessage());
			$this->assertStringContainsString('"side" = "source"', $e->getMessage());
			$this->assertStringContainsString('all 2 left items', $e->getMessage());
		}
	}

	public function testAnEmptyRightSideStillEmitsEveryLeftItemWithoutTheGuard(): void {
		$config = ['sideField' => 'side', 'rightValue' => 'source', 'leftKey' => 'externalId'];
		$out    = $this->node->execute(new FlowNodeCall(items: self::leftOnly(), config: $config, context: []));

		$this->assertCount(2, $out);
	}

	public function testTheGuardLetsARightSideWithItemsThrough(): void {
		$out = $this->join(['refuseEmptyRight' => true]);

		$this->assertSame(['u-2', 'u-4'], array_column($out, 'uuid'));
	}

	public function testRightItemsWithoutAKeyStillCountAsARightSide(): void {
		$items   = self::leftOnly();
		$items[] = FlowItems::item(json: ['side' => 'source']);
		$config  = ['sideField' => 'side', 'rightValue' => 'source', 'leftKey' => 'externalId', 'refuseEmptyRight' => true];
		$out     = $this->node->execute(new FlowNodeCall(items: $items, config: $config, context: []));

		$this->assertCount(2, $out);
	}

	public function testTheGuardIsPartOfTheConfigVocabulary(): void {
		$this->assertContains('refuseEmptyRight', $this->node->configKeys());
		$this->assertContains('refuseEmptyRight', array_column($this->node->configForm(), 'key'));
	}

	public function testEveryTextFieldOfTheFormCarriesItsLabelAndHelp(): void {
		$fields = array_column($this->node->configForm(), null, 'key');

		$this->assertSame(
			[
				'key'      => 'rightValue',
				'label'    => 'Right side value',
				'type'     => 'text',
				'help'     => 'Items whose side field (or branch) holds this value form the right side. Every other item is on the left side.',
				'required' => true,
			],
			$fields['rightValue']
		);
		foreach (['sideField', 'rightValue', 'leftKey', 'rightKey', 'matchedField'] as $key) {
			$this->assertSame('text', $fields[$key]['type'], $key);
			$this->assertNotSame('', $fields[$key]['label'], $key);
			$this->assertNotSame('', $fields[$key]['help'], $key);
		}

		$this->assertArrayNotHasKey('required', $fields['rightKey']);
	}
}
