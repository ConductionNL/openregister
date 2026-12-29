<?php

/**
 * ReindexScopeTest — the register and schema of a selection land on it as given and survive the stored form.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexScope::class)]
#[CoversClass(ReindexSelection::class)]
final class ReindexScopeTest extends TestCase {

	public function testAnIdSelectionHasNoScope(): void {
		$selection = new ReindexSelection(kind: ReindexSelection::KIND_IDS, ids: ['a']);

		$this->assertSame([null, null, ['a']], [$selection->registerId, $selection->schemaId, $selection->ids]);
	}//end testAnIdSelectionHasNoScope()

	public function testTheScopeLandsOnTheSelection(): void {
		$selection = new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 7), filters: ['a' => 'b']);

		$this->assertSame(
			['kind' => 'filter', 'register' => 3, 'schema' => 7, 'filters' => ['a' => 'b'], 'ids' => []],
			$selection->toArray()
		);
	}//end testTheScopeLandsOnTheSelection()

	public function testAStoredSelectionMissingItsSchemaKeepsOnlyTheRegister(): void {
		$selection = ReindexSelection::fromArray(stored: ['kind' => ReindexSelection::KIND_SCHEMA, 'register' => 3]);

		$this->assertSame([3, null], [$selection->registerId, $selection->schemaId]);
		$this->assertEquals(new ReindexSelection(kind: ReindexSelection::KIND_SCHEMA, scope: new ReindexScope(registerId: 3)), $selection);
	}//end testAStoredSelectionMissingItsSchemaKeepsOnlyTheRegister()
}//end class
