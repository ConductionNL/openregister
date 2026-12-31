<?php

/**
 * HiddenParentsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\HiddenParents;
use PHPUnit\Framework\TestCase;

/**
 * The answer of a root read: the parent property and the hidden parent uuids.
 */
class HiddenParentsTest extends TestCase {

	public function testItKeepsTheParentPropertyAndTheUuids(): void {
		$hidden = new HiddenParents(parent: 'parentDepartment', uuids: ['root-b', 'gone']);

		$this->assertSame('parentDepartment', $hidden->parent);
		$this->assertSame(['root-b', 'gone'], $hidden->uuids);
	}

	public function testItCoversExactlyTheHiddenParents(): void {
		$hidden = new HiddenParents(parent: 'parent', uuids: ['p-1', '7']);

		$this->assertTrue($hidden->covers(parentId: 'p-1'));
		$this->assertTrue($hidden->covers(parentId: '7'));
		$this->assertFalse($hidden->covers(parentId: 'p-2'));
		$this->assertFalse($hidden->covers(parentId: 'P-1'));
		$this->assertFalse($hidden->covers(parentId: ''));
		$this->assertFalse($hidden->covers(parentId: null));
	}

	public function testWithoutHiddenParentsNothingIsCovered(): void {
		$this->assertFalse((new HiddenParents(parent: 'parent', uuids: []))->covers(parentId: 'p-1'));
	}
}
