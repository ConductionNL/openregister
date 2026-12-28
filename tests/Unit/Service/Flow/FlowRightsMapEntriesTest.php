<?php

/**
 * Unit tests for FlowRightsMapEntries.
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

use OCA\OpenRegister\Service\Flow\FlowRightsMapEntries;
use PHPUnit\Framework\TestCase;

/**
 * Which entries of a stored node-rights map the guard keeps.
 */
class FlowRightsMapEntriesTest extends TestCase {

	/**
	 * A non-empty type with a non-empty right or null is kept; an empty or numeric type, an empty right and a non-string right are dropped.
	 *
	 * @return void
	 */
	public function testOnlyWellFormedEntriesAreKept(): void {
		$decoded = [
			'http'   => 'flow.http',
			'mail'   => null,
			''       => 'flow.empty',
			0        => 'flow.numeric',
			'script' => '',
			'wait'   => 5,
			'form'   => ['flow.form'],
		];

		$this->assertSame(
			expected: ['http' => 'flow.http', 'mail' => null],
			actual: (new FlowRightsMapEntries())->wellFormed(decoded: $decoded)
		);
	}//end testOnlyWellFormedEntriesAreKept()
}//end class
