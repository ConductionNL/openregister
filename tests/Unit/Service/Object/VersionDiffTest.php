<?php

/**
 * Two versions of an object compared field by field, a relation with its ids and display names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\VersionDiff;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\VersionDiff
 */
class VersionDiffTest extends TestCase {

	/**
	 * A diff whose `assignee` and `watchers` fields are relations to known contacts.
	 *
	 * @return VersionDiff The diff.
	 */
	private static function diff(): VersionDiff {
		$names = ['contact-1' => 'Jan de Vries', 'contact-2' => 'Piet Jansen'];

		return new VersionDiff(
			relations: ['assignee', 'watchers'],
			display: static fn (string $id): ?string => ($names[$id] ?? null)
		);
	}//end diff()

	/**
	 * Scenario "Compare draft with published version": only the changed fields, each with old and new.
	 *
	 * @return void
	 */
	public function testOnlyTheChangedFieldsAreAnswered(): void {
		$old = ['title' => 'Overlast', 'status' => 'nieuw', 'zaaknummer' => 'Z-1'];
		$new = ['title' => 'Geluidsoverlast centrum', 'status' => 'in_behandeling', 'zaaknummer' => 'Z-1'];

		$this->assertSame(
			expected: [
				'title'  => ['old' => 'Overlast', 'new' => 'Geluidsoverlast centrum'],
				'status' => ['old' => 'nieuw', 'new' => 'in_behandeling'],
			],
			actual: self::diff()->changes(old: $old, new: $new)
		);
	}//end testOnlyTheChangedFieldsAreAnswered()

	/**
	 * An added field has no old value and a removed one no new value.
	 *
	 * @return void
	 */
	public function testAnAddedAndARemovedFieldAreChanges(): void {
		$changes = self::diff()->changes(old: ['gone' => 'x'], new: ['added' => 3]);

		$this->assertSame(expected: ['gone' => ['old' => 'x', 'new' => null], 'added' => ['old' => null, 'new' => 3]], actual: $changes);
	}//end testAnAddedAndARemovedFieldAreChanges()

	/**
	 * Scenario "Diff for relation changes": both ids and a display name on each side.
	 *
	 * @return void
	 */
	public function testARelationChangeShowsBothIdsAndTheirDisplayNames(): void {
		$changes = self::diff()->changes(old: ['assignee' => 'contact-1'], new: ['assignee' => ['id' => 'contact-2']]);

		$this->assertSame(
			expected: [
				'assignee' => [
					'old' => ['id' => 'contact-1', 'display' => 'Jan de Vries'],
					'new' => ['id' => 'contact-2', 'display' => 'Piet Jansen'],
				],
			],
			actual: $changes
		);
	}//end testARelationChangeShowsBothIdsAndTheirDisplayNames()

	/**
	 * A list relation answers a reference per item; an unknown id has no display name; a cleared one is null.
	 *
	 * @return void
	 */
	public function testAListRelationAndAnUnknownOrClearedReference(): void {
		$changes = self::diff()->changes(
			old: ['watchers' => ['contact-1'], 'assignee' => 'contact-9'],
			new: ['watchers' => [['uuid' => 'contact-2'], 'contact-9'], 'assignee' => null]
		);

		$this->assertSame(
			expected: [
				'old' => [['id' => 'contact-1', 'display' => 'Jan de Vries']],
				'new' => [['id' => 'contact-2', 'display' => 'Piet Jansen'], ['id' => 'contact-9', 'display' => null]],
			],
			actual: $changes['watchers']
		);
		$this->assertSame(expected: ['old' => ['id' => 'contact-9', 'display' => null], 'new' => null], actual: $changes['assignee']);
	}//end testAListRelationAndAnUnknownOrClearedReference()

	/**
	 * With unchanged fields asked for, they come marked `changed: false` and the changes stay as they are.
	 *
	 * @return void
	 */
	public function testUnchangedFieldsAreMarkedWhenAskedFor(): void {
		$all = self::diff()->withUnchanged(old: ['title' => 'a', 'status' => 'nieuw'], new: ['title' => 'b', 'status' => 'nieuw']);

		$this->assertSame(expected: ['old' => 'a', 'new' => 'b'], actual: $all['title']);
		$this->assertSame(expected: ['old' => 'nieuw', 'new' => 'nieuw', 'changed' => false], actual: $all['status']);
	}//end testUnchangedFieldsAreMarkedWhenAskedFor()

	/**
	 * Two equal versions have no changes.
	 *
	 * @return void
	 */
	public function testEqualVersionsHaveNoChanges(): void {
		$this->assertSame(expected: [], actual: self::diff()->changes(old: ['a' => [1, 2]], new: ['a' => [1, 2]]));
	}//end testEqualVersionsHaveNoChanges()
}//end class
