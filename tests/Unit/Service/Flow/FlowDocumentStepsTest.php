<?php

/**
 * FlowDocumentSteps reads the typed steps of a flow document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDocumentSteps;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
class FlowDocumentStepsTest extends TestCase {

	public function testTypedNodesAndEdgesBecomeSteps(): void {
		$document = [
			'nodes' => [['type' => ' http ', 'config' => ['url' => 'x'], 'name' => 'Call'], ['id' => 'n2', 'type' => 'wait']],
			'edges' => [['type' => 'mail', 'label' => 'Send']],
		];

		$this->assertSame(
			[
				['type' => 'http', 'config' => ['url' => 'x'], 'label' => 'Call'],
				['type' => 'wait', 'config' => [], 'label' => 'n2'],
				['type' => 'mail', 'config' => [], 'label' => 'Send'],
			],
			(new FlowDocumentSteps())->of($document)
		);
	}

	public function testUntypedAndMalformedEntriesAreSkipped(): void {
		$document = ['nodes' => ['text', ['type' => '  '], ['config' => []]], 'edges' => 'nope'];

		$this->assertSame([], (new FlowDocumentSteps())->of($document));
		$this->assertSame([], (new FlowDocumentSteps())->of([]));
	}

	public function testAMalformedConfigReadsAsEmpty(): void {
		$steps = (new FlowDocumentSteps())->of(['nodes' => [['type' => 'a', 'config' => 'bad', 'id' => 7]]]);

		$this->assertSame([['type' => 'a', 'config' => [], 'label' => '7']], $steps);
	}
}
