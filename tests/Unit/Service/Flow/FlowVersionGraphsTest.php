<?php

/**
 * FlowVersionGraphs bundles the graph collaborators and builds its own version numbering.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowDefinitionPin;
use OCA\OpenRegister\Service\Flow\FlowLifecycleGuard;
use OCA\OpenRegister\Service\Flow\FlowSemanticVersion;
use OCA\OpenRegister\Service\Flow\FlowTriggerIndex;
use OCA\OpenRegister\Service\Flow\FlowVersionGraphs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowVersionGraphs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSemanticVersion::class)]
class FlowVersionGraphsTest extends TestCase {

	/**
	 * The given collaborators are kept, the numbering is built, and the fields check is optional.
	 *
	 * @return void
	 */
	public function testItKeepsItsCollaboratorsAndBuildsTheNumbering(): void {
		$pin      = $this->createMock(originalClassName: FlowDefinitionPin::class);
		$guard    = $this->createMock(originalClassName: FlowLifecycleGuard::class);
		$triggers = $this->createMock(originalClassName: FlowTriggerIndex::class);

		$graphs = new FlowVersionGraphs(pin: $pin, guard: $guard, triggers: $triggers);

		$this->assertSame(expected: $pin, actual: $graphs->pin);
		$this->assertSame(expected: $guard, actual: $graphs->guard);
		$this->assertSame(expected: $triggers, actual: $graphs->triggers);
		$this->assertNull(actual: $graphs->fields);
		$this->assertInstanceOf(expected: FlowSemanticVersion::class, actual: $graphs->semver);
		$this->assertNotSame(
			expected: $graphs->semver,
			actual: (new FlowVersionGraphs(pin: $pin, guard: $guard, triggers: $triggers))->semver,
			message: 'each bundle builds its own numbering'
		);
	}//end testItKeepsItsCollaboratorsAndBuildsTheNumbering()
}//end class
