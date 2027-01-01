<?php

/**
 * Tests for ClassificationClearances.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ClassificationClearances;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The clearance half of a classification block.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-principals-clearance-comes-from-declared-group-mappings
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
final class ClassificationClearancesTest extends TestCase {

	/**
	 * The mappings come back as given.
	 *
	 * @return void
	 */
	public function testMappingsAreReturnedAsGiven(): void {
		$mappings = [['group' => 'a', 'level' => 'intern']];
		$rules    = new ClassificationClearances(mappings: $mappings, administrator: ClassificationScale::ADMINISTRATORS_TOP);

		$this->assertSame(expected: $mappings, actual: $rules->mappings());
	}//end testMappingsAreReturnedAsGiven()

	/**
	 * Only the groups setting binds administrators.
	 *
	 * @return void
	 */
	public function testOnlyTheGroupsSettingBindsAdministrators(): void {
		$groups = new ClassificationClearances(mappings: [], administrator: ClassificationScale::ADMINISTRATORS_FROM_GROUPS);
		$top    = new ClassificationClearances(mappings: [], administrator: ClassificationScale::ADMINISTRATORS_TOP);
		$bogus  = new ClassificationClearances(mappings: [], administrator: 'bogus');

		$this->assertTrue(condition: $groups->bindsAdministrators());
		$this->assertFalse(condition: $top->bindsAdministrators());
		$this->assertFalse(condition: $bogus->bindsAdministrators());
	}//end testOnlyTheGroupsSettingBindsAdministrators()
}//end class
