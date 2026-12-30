<?php

/**
 * RecordState names the lifecycle states of a record and the aliases that stand for each.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\RecordState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecordState::class)]
final class RecordStateTest extends TestCase {

	public function testEveryAliasCanonicalisesToAKnownState(): void {
		foreach (RecordState::CANONICAL as $alias => $state) {
			$this->assertContains($state, RecordState::ALL, "alias $alias maps outside the known states");
		}
	}

	public function testTheAliasListIsTheCanonicalMapsKeys(): void {
		$this->assertEqualsCanonicalizing(array_keys(RecordState::CANONICAL), RecordState::ALL_ALIASES);
	}

	public function testEveryStateNameIsItsOwnAlias(): void {
		foreach (RecordState::ALL as $state) {
			$this->assertSame($state, RecordState::CANONICAL[$state]);
		}
	}

	public function testTheDutchWordsMapToTheSameStatesAsTheEnglishOnes(): void {
		$this->assertSame(RecordState::SEMI_STATIC, RecordState::CANONICAL['gearchiveerd']);
		$this->assertSame(RecordState::TRANSFERRED, RecordState::CANONICAL['overgebracht']);
		$this->assertSame(RecordState::DESTROYED, RecordState::CANONICAL['vernietigd']);
		$this->assertSame(RecordState::ACTIVE, RecordState::CANONICAL['nog_te_archiveren']);
	}

	public function testOnlyATransferredOrDestroyedRecordIsImmutable(): void {
		foreach (RecordState::IMMUTABLE_ALIASES as $alias) {
			$this->assertContains(RecordState::CANONICAL[$alias], [RecordState::TRANSFERRED, RecordState::DESTROYED]);
		}

		foreach (RecordState::ALL_ALIASES as $alias) {
			if (in_array(RecordState::CANONICAL[$alias], [RecordState::TRANSFERRED, RecordState::DESTROYED], true) === true) {
				$this->assertContains($alias, RecordState::IMMUTABLE_ALIASES);
			}
		}
	}

	public function testTheSemiStaticAndDestroyedAliasListsMatchTheirStates(): void {
		foreach (RecordState::SEMI_STATIC_ALIASES as $alias) {
			$this->assertSame(RecordState::SEMI_STATIC, RecordState::CANONICAL[$alias]);
		}

		foreach (RecordState::DESTROYED_ALIASES as $alias) {
			$this->assertSame(RecordState::DESTROYED, RecordState::CANONICAL[$alias]);
		}
	}
}
