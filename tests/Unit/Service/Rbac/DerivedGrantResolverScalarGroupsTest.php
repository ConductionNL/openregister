<?php

/**
 * A derived-grant rule whose `groups` is neither a name nor a list grants no
 * group, so a rule without a role either is skipped and reported.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\DerivedGrantResolver;
use OCA\OpenRegister\Service\Rbac\GrantConstraints;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DerivedGrantResolver::class)]
#[UsesClass(GrantConstraints::class)]
final class DerivedGrantResolverScalarGroupsTest extends TestCase {

	public function testANumericGroupsValueGrantsNothingAndIsSkipped(): void {
		$derived = (new DerivedGrantResolver())->derive(
			claims: ['afdeling' => 'vergunningen'],
			rules: [['claim' => 'afdeling', 'equals' => 'vergunningen', 'groups' => 42]]
		);

		$this->assertSame([], $derived['grants']);
		$this->assertSame(['Rule 0 grants neither a group nor a role and was skipped.'], $derived['skipped']);
	}//end testANumericGroupsValueGrantsNothingAndIsSkipped()
}//end class
