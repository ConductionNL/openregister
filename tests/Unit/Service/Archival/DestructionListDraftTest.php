<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the destruction list draft shape (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\DestructionListDraft;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A new destruction list starts in review, and each object becomes one entry.
 */
class DestructionListDraftTest extends TestCase {

	/**
	 * An object with the given payload, retention and name.
	 *
	 * @param array<string, mixed> $data      The object payload.
	 * @param array<string, mixed> $retention The retention block.
	 * @param string|null          $name      The object name.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(array $data = [], array $retention = [], ?string $name = 'Zaak 1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setName($name);
		$object->setSchema('7');
		$object->setRegister('3');
		$object->setObject($data);
		$object->setRetention($retention);

		return $object;
	}//end object()

	/**
	 * A new list is in review, by its creator, with no exclusions, approvals or decisions yet.
	 *
	 * @return void
	 */
	public function testANewListIsInReview(): void {
		$list = (new DestructionListDraft())->inReview(createdBy: 'archivist', entries: [['uuid' => 'u-1']]);

		$this->assertSame(expected: 'in_review', actual: $list['status']);
		$this->assertSame(expected: 'archivist', actual: $list['createdBy']);
		$this->assertSame(expected: [['uuid' => 'u-1']], actual: $list['objects']);
		$this->assertSame(expected: [[], [], []], actual: [$list['excluded'], $list['approvals'], $list['decisions']]);
		$this->assertNotFalse(condition: \DateTime::createFromFormat(\DATE_ATOM, $list['createdAt']));
	}//end testANewListIsInReview()

	/**
	 * An entry carries the object, its retention and the action, with no reviewer yet.
	 *
	 * @return void
	 */
	public function testAnEntryDescribesTheObject(): void {
		$entry = (new DestructionListDraft())->entry(
			object: self::object(retention: ['archiefactiedatum' => '2025-01-01', 'classification' => '1.1']),
			action: 'vernietigen'
		);

		$this->assertSame(
			expected: [
				'uuid' => 'u-1', 'title' => 'Zaak 1', 'schema' => '7', 'register' => '3',
				'archiefactiedatum' => '2025-01-01', 'classification' => '1.1', 'action' => 'vernietigen',
				'softDeleted' => false, 'wooGepubliceerd' => false, 'reviewer' => null,
			],
			actual: $entry
		);
	}//end testAnEntryDescribesTheObject()

	/**
	 * An object without a name is titled by its uuid, and without retention has no dates.
	 *
	 * @return void
	 */
	public function testAnUnnamedObjectIsTitledByItsUuid(): void {
		$entry = (new DestructionListDraft())->entry(object: self::object(name: null), action: 'vernietigen');

		$this->assertSame(expected: 'u-1', actual: $entry['title']);
		$this->assertNull(actual: $entry['archiefactiedatum']);
	}//end testAnUnnamedObjectIsTitledByItsUuid()

	/**
	 * The three ways an object can be marked WOO-published.
	 *
	 * @return array<string, array{array<string, mixed>, array<string, mixed>, bool}>
	 */
	public static function wooMarks(): array {
		return [
			'payload flag' => [['woo_gepubliceerd' => true], [], true],
			'publication status' => [['publicatiestatus' => 'gepubliceerd'], [], true],
			'retention flag' => [[], ['wooPublished' => true], true],
			'a truthy string is no flag' => [['woo_gepubliceerd' => 'yes'], [], false],
			'another status' => [['publicatiestatus' => 'concept'], [], false],
		];
	}//end wooMarks()

	/**
	 * An entry says whether the object is WOO-published.
	 *
	 * @param array<string, mixed> $data      The payload.
	 * @param array<string, mixed> $retention The retention block.
	 * @param bool                 $published Whether it counts as published.
	 *
	 * @return void
	 */
	#[DataProvider('wooMarks')]
	public function testTheEntrySaysWhetherTheObjectIsWooPublished(array $data, array $retention, bool $published): void {
		$entry = (new DestructionListDraft())->entry(object: self::object(data: $data, retention: $retention), action: 'vernietigen');

		$this->assertSame(expected: $published, actual: $entry['wooGepubliceerd']);
	}//end testTheEntrySaysWhetherTheObjectIsWooPublished()

	/**
	 * An entry carries the conflicts found for it and whether that list was cut short.
	 *
	 * @return void
	 */
	public function testAnEntryCarriesItsLinkConflicts(): void {
		$entry = (new DestructionListDraft())->withConflicts(
			entry: ['uuid' => 'a'],
			found: ['conflicts' => [['uuid' => 'x'], ['uuid' => 'y']], 'truncated' => true]
		);

		$this->assertSame(
			expected: ['uuid' => 'a', 'linkConflicts' => [['uuid' => 'x'], ['uuid' => 'y']], 'linkConflictsTruncated' => true],
			actual: $entry
		);
	}//end testAnEntryCarriesItsLinkConflicts()

	/**
	 * The conflict count adds up the conflicts of every entry, and is zero without any.
	 *
	 * @return void
	 */
	public function testTheConflictCountAddsUpEveryEntry(): void {
		$draft = new DestructionListDraft();

		$this->assertSame(
			expected: 3,
			actual: $draft->conflictCount(entries: [
				['linkConflicts' => [['uuid' => 'x'], ['uuid' => 'y']]],
				['linkConflicts' => []],
				['linkConflicts' => [['uuid' => 'z']]],
			])
		);
		$this->assertSame(expected: 0, actual: $draft->conflictCount(entries: []));
	}//end testTheConflictCountAddsUpEveryEntry()
}//end class
