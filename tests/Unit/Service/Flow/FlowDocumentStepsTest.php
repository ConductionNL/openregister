<?php

/**
 * Unit tests for FlowDocumentSteps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDocumentSteps;
use PHPUnit\Framework\TestCase;

/**
 * The typed steps a flow document declares, as the rights guard reads them.
 */
class FlowDocumentStepsTest extends TestCase {

	/**
	 * Nodes come before edges, an entry without a type or that is not an array is skipped, and the label falls back to name, id, then position.
	 *
	 * @return void
	 */
	public function testStepsAreReadFromNodesThenEdges(): void {
		$document = [
			'nodes' => [
				['type' => ' http ', 'config' => ['url' => 'x'], 'label' => 'Call'],
				['type' => '', 'label' => 'Untyped'],
				'not an entry',
				['type' => 'mail', 'name' => 'Send'],
			],
			'edges' => [['type' => 'script', 'id' => 'e1', 'config' => 'broken'], ['type' => 'wait']],
		];

		$this->assertSame(
			expected: [
				['type' => 'http', 'config' => ['url' => 'x'], 'label' => 'Call'],
				['type' => 'mail', 'config' => [], 'label' => 'Send'],
				['type' => 'script', 'config' => [], 'label' => 'e1'],
				['type' => 'wait', 'config' => [], 'label' => '1'],
			],
			actual: (new FlowDocumentSteps())->of(document: $document)
		);
	}//end testStepsAreReadFromNodesThenEdges()

	/**
	 * A document without lists, or with lists that are not arrays, has no steps.
	 *
	 * @return void
	 */
	public function testADocumentWithoutListsHasNoSteps(): void {
		$steps = new FlowDocumentSteps();

		$this->assertSame(expected: [], actual: $steps->of(document: []));
		$this->assertSame(expected: [], actual: $steps->of(document: ['nodes' => 'x', 'edges' => null]));
	}//end testADocumentWithoutListsHasNoSteps()
}//end class
