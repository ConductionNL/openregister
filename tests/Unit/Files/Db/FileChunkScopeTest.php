<?php

/**
 * Unit tests for FileChunkScope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

use OCA\OpenRegister\Files\Db\FileChunkScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A chunk search's scope keeps its file ids and limit, and lists the ids for the ranked statement.
 */
#[CoversClass(\OCA\OpenRegister\Files\Db\FileChunkScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FileChunkScopeTest extends TestCase {

	public function testItKeepsTheIdsAndTheLimit(): void {
		$scope = new FileChunkScope(ids: [3, 7], limit: 25);

		$this->assertSame([3, 7], $scope->ids);
		$this->assertSame(25, $scope->limit);
	}

	public function testTheIdListIsCommaSeparated(): void {
		$this->assertSame('3,7,11', (new FileChunkScope(ids: [3, 7, 11], limit: 1))->idList());
		$this->assertSame('42', (new FileChunkScope(ids: [42], limit: 1))->idList());
	}
}//end class
