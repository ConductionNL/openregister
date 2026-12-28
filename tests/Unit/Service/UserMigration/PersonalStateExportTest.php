<?php

/**
 * The export of a personal state: ids leave as portable slugs, moments as ATOM strings.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Service\UserMigration\PersonalStateExport;
use OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator;
use OCA\OpenRegister\Service\UserMigration\PersonalStateReader;
use OCA\OpenRegister\Service\UserMigration\PersonalStateStores;
use OCA\OpenRegister\Service\UserMigration\RegisterReferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-PUM-001: what an export carries.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\PersonalStateStores::class)]
final class PersonalStateExportTest extends TestCase {

	public function testIdsLeaveAsSlugsAndMomentsAsAtom(): void {
		$created = new DateTimeImmutable('2026-12-01T10:00:00+00:00');

		$reader = $this->createMock(PersonalStateReader::class);
		$reader->method('feedTokens')->with('alice')->willReturn([
			['label' => 'Zaken', 'scopeType' => PersonalStateMigrator::FEED_SCOPE_SCHEMA, 'scopeId' => '9', 'createdAt' => $created, 'expiresAt' => null, 'revokedAt' => null, 'lastReadAt' => null],
			['label' => 'Alles', 'scopeType' => 'all', 'scopeId' => '9', 'createdAt' => $created, 'expiresAt' => null, 'revokedAt' => null, 'lastReadAt' => null],
		]);
		$reader->method('notes')->willReturn([['id' => 1]]);
		$reader->method('timelineEntries')->willReturn([
			['objectUuid' => 'u-2', 'register' => 3, 'schema' => 9, 'kind' => 'note', 'visibility' => 'private', 'message' => 'hi', 'created' => $created],
		]);
		$reader->method('recents')->willReturn([['objectUuid' => 'u-3']]);
		$reader->method('notificationPreferences')->willReturn([['key' => 'notification_pref/zaak']]);

		$references = $this->createMock(RegisterReferences::class);
		$references->method('portable')->willReturnCallback(
			static fn (string $kind, string|int $reference): string => ([
				RegisterReferences::REGISTER => ['3' => 'zaken'],
				RegisterReferences::SCHEMA => ['9' => 'zaak'],
			][$kind][(string)$reference] ?? (string)$reference)
		);

		$follows = $this->createMock(ObjectFollowsInterface::class);
		$follows->method('followsOf')->with('alice')->willReturn([
			['objectUuid' => 'u-1', 'register' => 3, 'schema' => 9, 'notify' => false],
		]);

		$state = (new PersonalStateExport(
			stores: new PersonalStateStores(reader: $reader, references: $references, follows: $follows)
		))->collect(uid: 'alice');

		$this->assertSame([['objectUuid' => 'u-1', 'register' => 'zaken', 'schema' => 'zaak', 'notify' => false]], $state['watches']);
		$this->assertSame('zaak', $state['feedTokens'][0]['scopeId']);
		$this->assertSame('9', $state['feedTokens'][1]['scopeId'], 'only a schema-scoped token gets a slug');
		$this->assertSame('2026-12-01T10:00:00+00:00', $state['feedTokens'][0]['createdAt']);
		$this->assertNull($state['feedTokens'][0]['expiresAt']);
		$this->assertSame(
			[['objectUuid' => 'u-2', 'register' => 'zaken', 'schema' => 'zaak', 'kind' => 'note', 'visibility' => 'private', 'message' => 'hi', 'createdAt' => '2026-12-01T10:00:00+00:00']],
			$state['timelineEntries']
		);
		$this->assertSame([['id' => 1]], $state['notes']);
		$this->assertSame([['objectUuid' => 'u-3']], $state['recents']);
		$this->assertSame([['key' => 'notification_pref/zaak']], $state['notificationPreferences']);
	}//end testIdsLeaveAsSlugsAndMomentsAsAtom()
}//end class
