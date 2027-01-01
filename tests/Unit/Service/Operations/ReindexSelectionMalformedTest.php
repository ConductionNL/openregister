<?php

/**
 * ReindexSelection tolerates malformed stored filters, ids and @self blocks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexSelection::class)]
#[UsesClass(ReindexScope::class)]
final class ReindexSelectionMalformedTest extends TestCase {

	/**
	 * A stored selection whose filters and ids are no lists reads as empty ones.
	 *
	 * @return void
	 */
	public function testNonArrayStoredFiltersAndIdsReadAsEmpty(): void {
		$selection = ReindexSelection::fromArray(['kind' => ReindexSelection::KIND_FILTER, 'register' => 3, 'schema' => 4, 'filters' => 'x', 'ids' => 7]);

		$this->assertSame([], $selection->filters);
		$this->assertSame([], $selection->ids);
		$this->assertSame(3, $selection->registerId);
	}//end testNonArrayStoredFiltersAndIdsReadAsEmpty()

	/**
	 * A filter whose @self is no array is replaced by the selection's own scope.
	 *
	 * @return void
	 */
	public function testANonArraySelfFilterIsReplacedByTheScope(): void {
		$selection = new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 4), filters: ['@self' => 'junk', 'title' => 'a']);

		$query = $selection->query();

		$this->assertSame(['register' => 3, 'schema' => 4], $query['@self']);
		$this->assertSame('a', $query['title']);
	}//end testANonArraySelfFilterIsReplacedByTheScope()
}//end class
