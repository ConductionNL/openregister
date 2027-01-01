<?php

/**
 * The document-steps reader: the typed steps of a flow document's nodes and edges.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDocumentSteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowDocumentSteps::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowDocumentStepsTest extends TestCase {

	/**
	 * Nodes come first, then edges, each with its type, config and a label.
	 *
	 * @return void
	 */
	public function testNodesThenEdgesWithTheirTypeConfigAndLabel(): void {
		$steps = (new FlowDocumentSteps())->of(document: [
			'nodes' => [['type' => ' a.node ', 'config' => ['k' => 1], 'label' => 'First']],
			'edges' => [['type' => 'an.edge', 'name' => 'Link']],
		]);

		$this->assertSame(
			[
				['type' => 'a.node', 'config' => ['k' => 1], 'label' => 'First'],
				['type' => 'an.edge', 'config' => [], 'label' => 'Link'],
			],
			$steps
		);
	}//end testNodesThenEdgesWithTheirTypeConfigAndLabel()

	/**
	 * The label falls back to the id, then to the list index.
	 *
	 * @return void
	 */
	public function testTheLabelFallsBackToTheIdThenTheIndex(): void {
		$steps = (new FlowDocumentSteps())->of(document: ['nodes' => [['type' => 'x', 'id' => 'n1'], ['type' => 'y']]]);

		$this->assertSame('n1', $steps[0]['label']);
		$this->assertSame('1', $steps[1]['label']);
	}//end testTheLabelFallsBackToTheIdThenTheIndex()

	/**
	 * Entries that are no array or carry no type are left out, and a bad config becomes empty.
	 *
	 * @return void
	 */
	public function testEntriesWithoutATypeAreSkippedAndABadConfigIsEmpty(): void {
		$steps = (new FlowDocumentSteps())->of(document: [
			'nodes' => ['text', ['type' => ''], ['type' => '  '], ['type' => 'ok', 'config' => 'not-an-array']],
			'edges' => 'not-a-list',
		]);

		$this->assertCount(1, $steps);
		$this->assertSame(['type' => 'ok', 'config' => [], 'label' => '3'], $steps[0]);
		$this->assertSame([], (new FlowDocumentSteps())->of(document: []));
	}//end testEntriesWithoutATypeAreSkippedAndABadConfigIsEmpty()
}//end class
