<?php

/**
 * The draft version and upload session mappers against their migrated tables.
 *
 * Both mappers were only reached through mocked query builders. These tests run
 * their queries as SQL on `openregister_object_drafts` and
 * `openregister_upload_sessions`: an object's drafts and those of many objects
 * in id order (blanks, repeats and non-strings ignored), a draft by key and by
 * uuid, an upload session by its id, and the expired sessions oldest first,
 * capped.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\UploadSession;
use OCA\OpenRegister\Db\UploadSessionMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\DraftVersionMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\UploadSessionMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\UploadSession::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DraftVersionAndUploadSessionMappersMigratedTest extends TestCase {

	private MigratedSqliteDatabase $database;

	protected function setUp(): void {
		$this->database = new MigratedSqliteDatabase(
			$this,
			['openregister_object_drafts', 'openregister_upload_sessions']
		);
	}//end setUp()

	/**
	 * The ids of the given entities, in the order they came back.
	 *
	 * @param array $rows The entities.
	 *
	 * @return int[]
	 */
	private static function ids(array $rows): array {
		return array_map(static fn ($row): int => (int) $row->getId(), $rows);
	}//end ids()

	/**
	 * Drafts per object and per set of objects in id order; by key and by uuid, null when absent.
	 *
	 * @return void
	 */
	public function testDrafts(): void {
		$mapper = new DraftVersionMapper(db: $this->database->idbConnection());
		$rows   = [];
		foreach ([['d-1', 'obj-a', 'main'], ['d-2', 'obj-b', 'main'], ['d-3', 'obj-a', 'alt'], ['d-4', 'obj-c', 'main']] as [$uuid, $object, $key]) {
			$draft = new DraftVersion();
			$draft->setUuid($uuid);
			$draft->setObjectUuid($object);
			$draft->setDraftKey($key);
			$rows[$uuid] = $mapper->insert(entity: $draft);
		}

		self::assertSame(self::ids([$rows['d-1'], $rows['d-3']]), self::ids($mapper->findForObject(objectUuid: 'obj-a')));
		self::assertSame([], $mapper->findForObject(objectUuid: 'obj-z'));
		self::assertSame('d-3', $mapper->findByKey(objectUuid: 'obj-a', key: 'alt')->getUuid());
		self::assertNull($mapper->findByKey(objectUuid: 'obj-b', key: 'alt'));
		self::assertSame('obj-c', $mapper->findByUuid(uuid: 'd-4')->getObjectUuid());
		self::assertNull($mapper->findByUuid(uuid: 'd-9'));

		self::assertSame(
			self::ids([$rows['d-1'], $rows['d-2'], $rows['d-3']]),
			self::ids($mapper->findForObjects(objectUuids: ['obj-b', '', 'obj-a', 'obj-a', 42, null]))
		);
		self::assertSame([], $mapper->findForObjects(objectUuids: ['', null]));
	}//end testDrafts()

	/**
	 * An upload session that expires on the given day.
	 *
	 * @param string $uploadId The upload id.
	 * @param string $expires  When it expires.
	 *
	 * @return UploadSession
	 */
	private static function session(string $uploadId, string $expires): UploadSession {
		$session = new UploadSession();
		$session->setUploadId($uploadId);
		$session->setUserId('jan');
		$session->setObjectUuid('obj-a');
		$session->setName('file.pdf');
		$session->setSize(10);
		$session->setSha256(str_repeat('a', 64));
		$session->setPartSize(5);
		$session->setExpiresAt(new DateTime($expires));
		$session->setCreated(new DateTime('2026-01-01'));
		return $session;
	}//end session()

	/**
	 * A session is found by upload id; expired sessions come back in id order, capped.
	 *
	 * @return void
	 */
	public function testUploadSessions(): void {
		$mapper = new UploadSessionMapper(db: $this->database->idbConnection());
		$first  = $mapper->insert(entity: self::session('u-1', '2026-01-02'));
		$mapper->insert(entity: self::session('u-2', '2026-03-01'));
		$third = $mapper->insert(entity: self::session('u-3', '2026-01-03'));

		self::assertSame('2026-03-01', $mapper->findByUploadId(uploadId: 'u-2')->getExpiresAt()->format('Y-m-d'));
		self::assertNull($mapper->findByUploadId(uploadId: 'u-9'));

		$now = new DateTime('2026-02-01');
		self::assertSame(self::ids([$first, $third]), self::ids($mapper->findExpired(now: $now)));
		self::assertSame(self::ids([$first]), self::ids($mapper->findExpired(now: $now, limit: 1)));
		self::assertSame([], $mapper->findExpired(now: new DateTime('2025-12-31')));
	}//end testUploadSessions()
}//end class
