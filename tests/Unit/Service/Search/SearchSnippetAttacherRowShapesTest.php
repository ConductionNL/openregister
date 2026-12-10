<?php

/**
 * SearchSnippetAttacher leaves rows it cannot read as they came.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Search\SearchSnippetAttacher
 * @uses   \OCA\OpenRegister\Service\Search\SnippetBuilder
 */
final class SearchSnippetAttacherRowShapesTest extends TestCase {

	/**
	 * A row that is no array, and rows whose schema is extended without an id or empty, are returned unchanged
	 * without any schema read.
	 *
	 * @return void
	 */
	public function testUnreadableRowsPassThroughUnchanged(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$rows = [
			'scalar-row',
			['@self' => ['schema' => ['title' => 'no id']], 'title' => 'fiets'],
			['@self' => ['schema' => ''], 'title' => 'fiets'],
		];

		$result = (new SearchSnippetAttacher($schemas))->attach(['results' => $rows], ['_search' => 'fiets', '_snippet' => true]);

		$this->assertSame($rows, $result['results']);
	}//end testUnreadableRowsPassThroughUnchanged()
}//end class
