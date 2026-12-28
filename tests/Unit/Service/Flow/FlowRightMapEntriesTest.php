<?php

/**
 * FlowRightMapEntries keeps the well-formed entries of the stored map.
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

use OCA\OpenRegister\Service\Flow\FlowRightMapEntries;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
class FlowRightMapEntriesTest extends TestCase {

	public function testOnlyWellFormedEntriesSurvive(): void {
		$stored = ['http' => 'flow.http', 'wait' => null, '' => 'flow.x', 'mail' => '', 'sms' => 5, 0 => 'flow.y'];

		$this->assertSame(['http' => 'flow.http', 'wait' => null], (new FlowRightMapEntries())->wellFormed($stored));
	}

	public function testAnEmptyStoredMapGivesAnEmptyMap(): void {
		$this->assertSame([], (new FlowRightMapEntries())->wellFormed([]));
	}
}
