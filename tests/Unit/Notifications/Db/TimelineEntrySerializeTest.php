<?php

/**
 * A timeline entry serializes every column, in a fixed order, and declares its column types.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Notifications\Db\TimelineEntry::class)]
final class TimelineEntrySerializeTest extends TestCase {

	/**
	 * A fully filled entry answers every key, in the API's order, with its value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testAFilledEntrySerializesEveryKeyInOrder(): void {
		$at = new DateTime('2026-12-14T01:02:03+00:00');

		$entry = new TimelineEntry();
		$entry->setId(7);
		$entry->setUuid('entry-uuid');
		$entry->setObjectUuid('object-uuid');
		$entry->setRegister('reg');
		$entry->setSchema('sch');
		$entry->setCommentId(42);
		$entry->setKind('note');
		$entry->setAuthor('alice');
		$entry->setVisibility('internal');
		$entry->setMessage('Hello');
		$entry->setFields(['status' => 'open']);
		$entry->setFollowUp('2026-12-20');
		$entry->setClosedBy('bob');
		$entry->setClosedAt($at);
		$entry->setPinned(true);
		$entry->setPinnedBy('carol');
		$entry->setPinnedAt($at);
		$entry->setLanguage('nl');
		$entry->setAudienceGroupList(['team-a', 'team-b']);
		$entry->setRawSource('raw mail');
		$entry->setSiblings(['sibling-1']);
		$entry->setWithdrawnBy('dave');
		$entry->setWithdrawnAt($at);
		$entry->setWithdrawnReason('typo');
		$entry->setCreated($at);
		$entry->setUpdated($at);

		$this->assertSame(
			[
				'id' => 'entry-uuid',
				'rowId' => 7,
				'objectUuid' => 'object-uuid',
				'register' => 'reg',
				'schema' => 'sch',
				'commentId' => 42,
				'kind' => 'note',
				'author' => 'alice',
				'visibility' => 'internal',
				'message' => 'Hello',
				'fields' => ['status' => 'open'],
				'followUp' => '2026-12-20',
				'closedBy' => 'bob',
				'closedAt' => '2026-12-14T01:02:03+00:00',
				'pinned' => true,
				'pinnedBy' => 'carol',
				'pinnedAt' => '2026-12-14T01:02:03+00:00',
				'language' => 'nl',
				'audienceGroups' => ['team-a', 'team-b'],
				'hasSource' => true,
				'siblings' => ['sibling-1'],
				'withdrawn' => ['by' => 'dave', 'at' => '2026-12-14T01:02:03+00:00', 'reason' => 'typo'],
				'created' => '2026-12-14T01:02:03+00:00',
				'updated' => '2026-12-14T01:02:03+00:00',
			],
			$entry->jsonSerialize()
		);
	}//end testAFilledEntrySerializesEveryKeyInOrder()

	/**
	 * A fresh entry answers nulls, false, empty lists and no withdrawal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testAFreshEntrySerializesItsDefaults(): void {
		$json = (new TimelineEntry())->jsonSerialize();

		$this->assertFalse($json['pinned']);
		$this->assertFalse($json['hasSource']);
		$this->assertSame([], $json['siblings']);
		$this->assertSame([], $json['audienceGroups']);
		$this->assertNull($json['withdrawn']);
		$this->assertNull($json['closedAt']);
		$this->assertNull($json['created']);
	}//end testAFreshEntrySerializesItsDefaults()

	/**
	 * Every column is declared with its type, in the table's order.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function testEveryColumnDeclaresItsType(): void {
		$this->assertSame(
			[
				'id' => 'integer',
				'uuid' => 'string',
				'objectUuid' => 'string',
				'register' => 'string',
				'schema' => 'string',
				'commentId' => 'integer',
				'kind' => 'string',
				'author' => 'string',
				'visibility' => 'string',
				'message' => 'string',
				'fields' => 'json',
				'followUp' => 'string',
				'closedBy' => 'string',
				'closedAt' => 'datetime',
				'pinned' => 'boolean',
				'pinnedBy' => 'string',
				'pinnedAt' => 'datetime',
				'language' => 'string',
				'audienceGroups' => 'string',
				'withdrawnBy' => 'string',
				'withdrawnAt' => 'datetime',
				'withdrawnReason' => 'string',
				'rawSource' => 'string',
				'rawHeaders' => 'json',
				'siblings' => 'json',
				'created' => 'datetime',
				'updated' => 'datetime',
			],
			(new TimelineEntry())->getFieldTypes()
		);
	}//end testEveryColumnDeclaresItsType()
}//end class
