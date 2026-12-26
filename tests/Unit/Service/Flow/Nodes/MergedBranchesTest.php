<?php

/**
 * MergedBranches: a merge records the branch, or branches, each item arrived over.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\MergedBranches;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md#requirement-a-merge-records-which-branch-each-item-came-from
 */
class MergedBranchesTest extends TestCase {

	/**
	 * @param array<string, mixed> $json
	 *
	 * @return array<string, mixed>
	 */
	private function on(string $branch, array $json = []): array {
		return FlowItems::onBranch(FlowItems::item(json: $json), $branch);
	}

	public function testARecordMergedFromSeveralBranchesGetsTheListOnce(): void {
		$merged = MergedBranches::forConfig(['branchField' => ' via ']);
		$merged->add($this->on('left'));
		$merged->add($this->on('right'));
		$merged->add($this->on('left'));
		$merged->add(FlowItems::item(json: []));

		$item = $merged->item(['k' => 1], new FlowItemOptions());

		$this->assertSame(['k' => 1, 'via' => ['left', 'right']], $item[FlowItems::JSON]);
		$this->assertNull(FlowItems::branchOf($item));
	}

	public function testAFreshCopyKeepsTheFieldButForgetsTheBranches(): void {
		$merged = MergedBranches::forConfig(['branchField' => 'via']);
		$merged->add($this->on('left'));

		$item = $merged->fresh()->item(['k' => 1], new FlowItemOptions());

		$this->assertSame(['k' => 1], $item[FlowItems::JSON]);
	}

	public function testPassOnKeepsTheSingleBranchOnTheItemAndInTheField(): void {
		$source = FlowItems::onBranch(FlowItems::item(json: ['n' => 3], options: new FlowItemOptions(binary: ['f' => ['x']])), 'only');

		$item = MergedBranches::forConfig(['branchField' => 'b.c'])->passOn($source, 4);

		$this->assertSame(['n' => 3, 'b' => ['c' => 'only']], $item[FlowItems::JSON]);
		$this->assertSame(['f' => ['x']], $item[FlowItems::BINARY]);
		$this->assertSame(['item' => 4], $item[FlowItems::PAIRED_ITEM]);
		$this->assertSame('only', FlowItems::branchOf($item));
	}

	public function testWithoutAFieldTheBranchStaysOnTheItemOnly(): void {
		$item = MergedBranches::forConfig([])->passOn($this->on('only', ['n' => 1]), 0);

		$this->assertSame(['n' => 1], $item[FlowItems::JSON]);
		$this->assertSame('only', FlowItems::branchOf($item));
	}

	public function testTheFormFieldIsTheOptionalBranchField(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$field = MergedBranches::formField($l10n);

		$this->assertSame(MergedBranches::FIELD_KEY, $field['key']);
		$this->assertSame('Branch field', $field['label']);
		$this->assertSame('text', $field['type']);
		$this->assertStringStartsWith('Optional.', $field['help']);
	}
}
