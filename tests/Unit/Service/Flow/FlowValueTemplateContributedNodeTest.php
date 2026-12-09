<?php

/**
 * The template seam a contributed flow node renders its authored values through (#3287).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/specs/flow-engine-consumer-seams/spec.md#requirement-a-contributed-node-renders-its-authored-values-through-the-engines-template-seam
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use PHPUnit\Framework\TestCase;

/**
 * What dossiq's assignee node stored as the literal '{{ case.assignee }}' renders through the seam.
 */
final class FlowValueTemplateContributedNodeTest extends TestCase {

	/**
	 * An authored assignee, and a map of config values, render against the item's record.
	 *
	 * @return void
	 */
	public function testAContributedNodeRendersAnAuthoredAssignee(): void {
		$item = ['case' => ['assignee' => 'alice', 'title' => 'Lindelaan']];

		$this->assertSame(expected: 'alice', actual: FlowValueTemplate::render(value: '{{ case.assignee }}', json: $item));
		$this->assertSame(
			expected: ['assignee' => 'alice', 'subject' => 'Zaak Lindelaan', 'priority' => 3, 'notify' => true],
			actual: FlowValueTemplate::render(
				value: ['assignee' => '{{case.assignee}}', 'subject' => 'Zaak {{ case.title }}', 'priority' => 3, 'notify' => true],
				json: $item
			)
		);
	}//end testAContributedNodeRendersAnAuthoredAssignee()

	/**
	 * A placeholder the item cannot fill renders empty and is named, so the node can refuse.
	 *
	 * @return void
	 */
	public function testAnUnfilledPlaceholderIsReported(): void {
		$rendered = FlowValueTemplate::renderTracked(value: 'lock {{ repo }}', json: []);

		$this->assertSame(expected: ['value' => 'lock ', 'unresolved' => ['repo']], actual: $rendered);
	}//end testAnUnfilledPlaceholderIsReported()
}//end class
