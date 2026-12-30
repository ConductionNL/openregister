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
			$this->assertContains(needle: $state, haystack: RecordState::ALL, message: "alias $alias maps outside the known states");
		}
	}

	public function testTheAliasListIsTheCanonicalMapsKeys(): void {
		$this->assertEqualsCanonicalizing(expected: array_keys(RecordState::CANONICAL), actual: RecordState::ALL_ALIASES);
	}

	public function testEveryStateNameIsItsOwnAlias(): void {
		foreach (RecordState::ALL as $state) {
			$this->assertSame(expected: $state, actual: RecordState::CANONICAL[$state]);
		}
	}

	public function testTheDutchWordsMapToTheSameStatesAsTheEnglishOnes(): void {
		$this->assertSame(expected: RecordState::SEMI_STATIC, actual: RecordState::CANONICAL['gearchiveerd']);
		$this->assertSame(expected: RecordState::TRANSFERRED, actual: RecordState::CANONICAL['overgebracht']);
		$this->assertSame(expected: RecordState::DESTROYED, actual: RecordState::CANONICAL['vernietigd']);
		$this->assertSame(expected: RecordState::ACTIVE, actual: RecordState::CANONICAL['nog_te_archiveren']);
	}

	public function testOnlyATransferredOrDestroyedRecordIsImmutable(): void {
		foreach (RecordState::IMMUTABLE_ALIASES as $alias) {
			$this->assertContains(needle: RecordState::CANONICAL[$alias], haystack: [RecordState::TRANSFERRED, RecordState::DESTROYED]);
		}

		foreach (RecordState::ALL_ALIASES as $alias) {
			if (in_array(RecordState::CANONICAL[$alias], [RecordState::TRANSFERRED, RecordState::DESTROYED], true) === true) {
				$this->assertContains(needle: $alias, haystack: RecordState::IMMUTABLE_ALIASES);
			}
		}
	}

	public function testTheSemiStaticAndDestroyedAliasListsMatchTheirStates(): void {
		foreach (RecordState::SEMI_STATIC_ALIASES as $alias) {
			$this->assertSame(expected: RecordState::SEMI_STATIC, actual: RecordState::CANONICAL[$alias]);
		}

		foreach (RecordState::DESTROYED_ALIASES as $alias) {
			$this->assertSame(expected: RecordState::DESTROYED, actual: RecordState::CANONICAL[$alias]);
		}
	}
}
