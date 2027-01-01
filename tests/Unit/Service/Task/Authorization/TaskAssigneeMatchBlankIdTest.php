<?php

/**
 * A typed assignee whose id is blank names nobody, even for a type a resolver handles.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task\Authorization;

use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistry;
use OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups;
use OCA\OpenRegister\Service\Task\Authorization\TaskAssigneeMatch;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskAssigneeMatch::class)]
#[UsesClass(PrincipalReference::class)]
#[UsesClass(FailClosedGroups::class)]
final class TaskAssigneeMatchBlankIdTest extends TestCase {

	public function testABlankIdOfAKnownTypeMatchesNobody(): void {
		$principals = $this->createMock(PrincipalResolverRegistry::class);
		$principals->method('has')->with('role')->willReturn(true);
		$principals->expects($this->never())->method('resolve');

		$match = new TaskAssigneeMatch(new FailClosedGroups(null), $principals);

		$this->assertFalse($match->matches(assignee: 'role:   ', uid: 'kees'));
	}//end testABlankIdOfAKnownTypeMatchesNobody()
}//end class
