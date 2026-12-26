<?php

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateInterval;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SoftDeletion;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ObjectEntityTest extends TestCase {
	private ObjectEntity $entity;

	protected function setUp(): void {
		$this->entity = new ObjectEntity();
	}

	private function mockUserSession(string $uid = 'testuser'): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}

	private function mockNoUserSession(): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		return $session;
	}

	// --- filterAsRecord ---

	public function testFilterAsRecordAddsNoSelfToARowWithoutOne(): void {
		$this->entity->setUuid('record-1');
		$this->entity->setOrganisation('org-a');
		$seen = null;

		$filtered = $this->entity->filterAsRecord(
			['title' => 'x'],
			static function (array $probe) use (&$seen): array {
				$seen = $probe;
				return $probe;
			}
		);

		$this->assertSame(['title' => 'x'], $filtered);
		$this->assertSame('record-1', $seen['@self']['id']);
		$this->assertSame('org-a', $seen['@self']['organisation']);
	}

	public function testFilterAsRecordGivesARowItsOwnSelfBack(): void {
		$this->entity->setUuid('record-1');
		$own = ['id' => 'as-rendered', 'organisation' => 'as-rendered-org'];
		$seen = null;

		$filtered = $this->entity->filterAsRecord(
			['title' => 'x', '@self' => $own],
			static function (array $probe) use (&$seen): array {
				$seen = $probe;
				return $probe;
			}
		);

		$this->assertSame(['title' => 'x', '@self' => $own], $filtered);
		$this->assertSame('record-1', $seen['@self']['id']);
	}

	public function testFilterAsRecordKeepsWhatTheFilterRemoves(): void {
		$filtered = $this->entity->filterAsRecord(
			['title' => 'x', 'secret' => 'y'],
			static function (array $probe): array {
				unset($probe['secret']);
				return $probe;
			}
		);

		$this->assertSame(['title' => 'x'], $filtered);
	}

	// --- Constructor ---

	public function testConstructorFieldTypes(): void {
		$types = $this->entity->getFieldTypes();
		$this->assertSame('string', $types['uuid']);
		$this->assertSame('string', $types['slug']);
		$this->assertSame('string', $types['uri']);
		$this->assertSame('string', $types['version']);
		$this->assertSame('string', $types['register']);
		$this->assertSame('string', $types['schema']);
		$this->assertSame('json', $types['object']);
		$this->assertSame('json', $types['files']);
		$this->assertSame('json', $types['relations']);
		$this->assertSame('json', $types['locked']);
		$this->assertSame('string', $types['owner']);
		$this->assertSame('json', $types['authorization']);
		$this->assertSame('string', $types['folder']);
		$this->assertSame('string', $types['application']);
		$this->assertSame('string', $types['organisation']);
		$this->assertSame('json', $types['validation']);
		$this->assertSame('json', $types['deleted']);
		$this->assertSame('json', $types['geo']);
		$this->assertSame('json', $types['retention']);
		$this->assertSame('string', $types['size']);
		$this->assertSame('string', $types['name']);
		$this->assertSame('string', $types['description']);
		$this->assertSame('string', $types['summary']);
		$this->assertSame('string', $types['image']);
		$this->assertSame('datetime', $types['updated']);
		$this->assertSame('datetime', $types['created']);
		$this->assertSame('json', $types['groups']);
		$this->assertSame('datetime', $types['expires']);
	}

	public function testConstructorDefaults(): void {
		$this->assertNull($this->entity->getUuid());
		$this->assertNull($this->entity->getName());
		$this->assertNull($this->entity->getOwner());
		$this->assertSame([], $this->entity->getFiles());
		$this->assertSame([], $this->entity->getRelations());
		$this->assertSame([], $this->entity->getAuthorization());
		$this->assertSame([], $this->entity->getValidation());
		$this->assertSame([], $this->entity->getDeleted());
		$this->assertSame([], $this->entity->getGeo());
		$this->assertSame([], $this->entity->getRetention());
		$this->assertSame([], $this->entity->getGroups());
	}

	// --- soft-delete predicate ---

	/**
	 * The trap this predicate exists to close: `getDeleted()` answers `[]` for a
	 * live object, so `=== null` is false for every object that has ever
	 * existed. A guard written that way does not guard, and on
	 * `DELETE /api/deleted/{uuid}` it permanently destroyed live records.
	 */
	public function testIsSoftDeletedIsFalseForALiveObjectEvenThoughGetDeletedIsNotNull(): void {
		$this->assertNotNull($this->entity->getDeleted());
		$this->assertSame([], $this->entity->getDeleted());
		$this->assertFalse($this->entity->isSoftDeleted());
	}

	public function testIsSoftDeletedIsTrueOnceDeletionMetadataIsSet(): void {
		$this->entity->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00', 'deletedBy' => 'admin']);

		$this->assertTrue($this->entity->isSoftDeleted());
	}

	public function testIsSoftDeletedIsFalseWhenDeletionMetadataIsClearedToNull(): void {
		$this->entity->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00']);
		$this->entity->setDeleted(null);

		$this->assertFalse($this->entity->isSoftDeleted());
	}

	// --- getter override ---

	public function testGetterReturnsEmptyArrayForNullArrayFields(): void {
		$this->assertSame([], $this->entity->getFiles());
		$this->assertSame([], $this->entity->getRelations());
		$this->assertSame([], $this->entity->getAuthorization());
		$this->assertSame([], $this->entity->getValidation());
		$this->assertSame([], $this->entity->getDeleted());
		$this->assertSame([], $this->entity->getGeo());
		$this->assertSame([], $this->entity->getRetention());
		$this->assertSame([], $this->entity->getGroups());
	}

	// --- getObject ---

	public function testGetObjectInjectsUuidAsId(): void {
		$this->entity->setUuid('my-uuid');
		$this->entity->setObject(['name' => 'Test']);
		$obj = $this->entity->getObject();
		$this->assertSame('my-uuid', $obj['id']);
		$this->assertSame('Test', $obj['name']);
	}

	public function testGetObjectIdIsFirstKey(): void {
		$this->entity->setUuid('uuid-1');
		$this->entity->setObject(['z' => 1, 'a' => 2]);
		$keys = array_keys($this->entity->getObject());
		$this->assertSame('id', $keys[0]);
	}

	public function testGetObjectWithNullObject(): void {
		$this->entity->setUuid('uuid-1');
		$obj = $this->entity->getObject();
		$this->assertSame(['id' => 'uuid-1'], $obj);
	}

	// --- getJsonFields ---

	public function testGetJsonFields(): void {
		$jsonFields = $this->entity->getJsonFields();
		$this->assertContains('object', $jsonFields);
		$this->assertContains('files', $jsonFields);
		$this->assertContains('relations', $jsonFields);
		$this->assertContains('locked', $jsonFields);
		$this->assertContains('authorization', $jsonFields);
		$this->assertContains('validation', $jsonFields);
		$this->assertContains('deleted', $jsonFields);
		$this->assertContains('geo', $jsonFields);
		$this->assertContains('retention', $jsonFields);
		$this->assertContains('groups', $jsonFields);
		$this->assertNotContains('uuid', $jsonFields);
		$this->assertNotContains('name', $jsonFields);
	}

	// --- hydrate ---

	public function testHydrateBasicFields(): void {
		$result = $this->entity->hydrate([
			'uuid' => 'test-uuid',
			'name' => 'Test Object',
			'owner' => 'admin',
		]);
		$this->assertSame('test-uuid', $this->entity->getUuid());
		$this->assertSame('Test Object', $this->entity->getName());
		$this->assertSame('admin', $this->entity->getOwner());
		$this->assertSame($this->entity, $result);
	}

	public function testHydrateConvertsEmptyJsonArraysToNull(): void {
		$this->entity->hydrate(['files' => [], 'relations' => []]);
		// Getter returns [] due to custom getter, but internal value is null
		$this->assertSame([], $this->entity->getFiles());
		$this->assertSame([], $this->entity->getRelations());
	}

	public function testHydrateIgnoresInvalidProperties(): void {
		$this->entity->hydrate(['name' => 'Valid', 'nonExistentProp' => 'ignored']);
		$this->assertSame('Valid', $this->entity->getName());
	}

	public function testHydrateAddsMetadataIfMissing(): void {
		$this->entity->hydrate(['name' => 'Test']);
		// Should not throw - metadata key is added automatically
		$this->assertSame('Test', $this->entity->getName());
	}

	// --- jsonSerialize ---

	public function testJsonSerializeStructure(): void {
		$this->entity->setUuid('test-uuid');
		$this->entity->setName('Test');
		$this->entity->setObject(['key' => 'value']);
		$json = $this->entity->jsonSerialize();

		$this->assertArrayHasKey('@self', $json);
		$this->assertArrayHasKey('id', $json);
		$this->assertSame('test-uuid', $json['id']);
		$this->assertSame('test-uuid', $json['@self']['id']);
		$this->assertSame('Test', $json['@self']['name']);
	}

	public function testJsonSerializeKeepsASchemasOwnIdProperty(): void {
		$this->entity->setUuid('own-id-uuid');
		$this->entity->setObject(['id' => 7, 'name' => 'x']);
		$json = $this->entity->jsonSerialize();

		$this->assertSame(7, $json['id']);
		$this->assertSame('own-id-uuid', $json['@self']['id']);
	}

	public function testJsonSerializeNameFallbackToUuid(): void {
		$this->entity->setUuid('fallback-uuid');
		$json = $this->entity->jsonSerialize();
		$this->assertSame('fallback-uuid', $json['@self']['name']);
	}

	public function testJsonSerializeDescriptionDoesNotFallBackToTheRowId(): void {
		$this->entity->setId(1);
		$this->entity->setUuid('no-description-uuid');
		$json = $this->entity->jsonSerialize();
		$this->assertNull($json['@self']['description']);
	}

	public function testJsonSerializeOrganisationLivesInSelfBlock(): void {
		// Production now namespaces organisation under @self so the top-
		// level body stays clean. Renamed from testJsonSerializeOrganisationAtTopLevel
		// since the asserted shape changed.
		$this->entity->setUuid('uuid');
		$this->entity->setOrganisation('org-uuid');
		$json = $this->entity->jsonSerialize();
		$this->assertSame('org-uuid', $json['@self']['organisation']);
	}

	// --- getObjectArray ---

	public function testGetObjectArrayContainsAllMetadataFields(): void {
		$this->entity->setUuid('uuid');
		$this->entity->setSlug('my-slug');
		$this->entity->setOwner('admin');
		$arr = $this->entity->getObjectArray();
		$this->assertArrayHasKey('id', $arr);
		$this->assertArrayHasKey('slug', $arr);
		$this->assertArrayHasKey('name', $arr);
		$this->assertArrayHasKey('description', $arr);
		$this->assertArrayHasKey('files', $arr);
		$this->assertArrayHasKey('relations', $arr);
		$this->assertArrayHasKey('locked', $arr);
		$this->assertArrayHasKey('owner', $arr);
		$this->assertArrayHasKey('updated', $arr);
		$this->assertArrayHasKey('created', $arr);
		$this->assertArrayHasKey('deleted', $arr);
		$this->assertArrayHasKey('source', $arr);
	}

	public function testGetObjectArraySelfOverrides(): void {
		$this->entity->setRegister('reg-1');
		$arr = $this->entity->getObjectArray([
			'@self' => ['register' => ['id' => 1, 'title' => 'Test Register']],
		]);
		$this->assertIsArray($arr['register']);
		$this->assertSame(1, $arr['register']['id']);
	}

	public function testGetObjectArrayRelevanceIncluded(): void {
		$ref = new \ReflectionProperty($this->entity, 'relevance');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 0.95);
		$arr = $this->entity->getObjectArray();
		$this->assertSame(0.95, $arr['relevance']);
	}

	public function testGetObjectArrayRelevanceExcluded(): void {
		$arr = $this->entity->getObjectArray();
		$this->assertArrayNotHasKey('relevance', $arr);
	}

	// --- isLocked ---

	public function testIsLockedFalseWhenNotLocked(): void {
		$this->assertFalse($this->entity->isLocked());
	}

	public function testIsLockedTrueWhenLocked(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => [
				'user' => 'testuser',
				'expiration' => $expiration->format('c'),
			],
		]);
		$this->assertTrue($this->entity->isLocked());
	}

	public function testIsLockedFalseWhenExpired(): void {
		$expiration = (new DateTime())->sub(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => [
				'user' => 'testuser',
				'expiration' => $expiration->format('c'),
			],
		]);
		$this->assertFalse($this->entity->isLocked());
	}

	public function testIsLockedLegacyFormat(): void {
		$lockedAt = (new DateTime())->sub(new DateInterval('PT10S'));
		$this->entity->hydrate([
			'locked' => [
				'user' => 'testuser',
				'lockedAt' => $lockedAt->format('c'),
				'duration' => 3600,
			],
		]);
		$this->assertTrue($this->entity->isLocked());
	}

	public function testIsLockedLegacyExpired(): void {
		$lockedAt = (new DateTime())->sub(new DateInterval('PT7200S'));
		$this->entity->hydrate([
			'locked' => [
				'user' => 'testuser',
				'lockedAt' => $lockedAt->format('c'),
				'duration' => 3600,
			],
		]);
		$this->assertFalse($this->entity->isLocked());
	}

	public function testIsLockedPermanentWhenNoExpiration(): void {
		$this->entity->hydrate([
			'locked' => ['user' => 'testuser'],
		]);
		$this->assertTrue($this->entity->isLocked());
	}

	// --- getLockInfo / getLockedBy ---

	public function testGetLockInfoWhenLocked(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$lockData = ['user' => 'testuser', 'expiration' => $expiration->format('c')];
		$this->entity->hydrate(['locked' => $lockData]);
		$this->assertSame($lockData, $this->entity->getLockInfo());
	}

	public function testGetLockInfoReturnsNullWhenNotLocked(): void {
		$this->assertNull($this->entity->getLockInfo());
	}

	public function testGetLockedByWhenLocked(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => ['user' => 'testuser', 'expiration' => $expiration->format('c')],
		]);
		$this->assertSame('testuser', $this->entity->getLockedBy());
	}

	public function testGetLockedByReturnsNullWhenNotLocked(): void {
		$this->assertNull($this->entity->getLockedBy());
	}

	// --- lock ---

	public function testLockNewLock(): void {
		$session = $this->mockUserSession('user1');
		$result = $this->entity->lock($session, 'editing', 3600);
		$this->assertTrue($result);

		// The old comment here claimed the payload "may not actually be set"
		// because of an Entity __call bug, and asserted only the return
		// value. It is not true: lock() does write the payload, and a test
		// that checks nothing about it is how the `user` vs `userId` key
		// mismatch in SaveObject's guard went unnoticed for so long.
		$payload = $this->entity->getLocked();
		$this->assertSame('user1', $payload['user']);
		$this->assertSame('editing', $payload['process']);
		$this->assertSame(3600, $payload['duration']);
		$this->assertSame(ObjectEntity::LOCK_KIND_USER, $payload['kind']);
	}

	public function testLockThrowsWithNoUser(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No user logged in');
		$this->entity->lock($this->mockNoUserSession());
	}

	public function testLockByDifferentUserThrows(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => ['user' => 'user1', 'expiration' => $expiration->format('c')],
		]);

		// The refusal now NAMES the holder rather than saying "another user":
		// a refusal that does not say who holds the lock leaves the reader
		// with nowhere to go. See the run-scoped-object-locking spec,
		// "A lock refuses a write and names its holder".
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Object is locked by user1');
		$this->entity->lock($this->mockUserSession('user2'));
	}

	// --- unlock ---

	public function testUnlockWhenNotLocked(): void {
		$this->assertTrue($this->entity->unlock($this->mockUserSession()));
	}

	public function testUnlockByOwner(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => ['user' => 'testuser', 'expiration' => $expiration->format('c')],
		]);
		$this->assertTrue($this->entity->unlock($this->mockUserSession('testuser')));
	}

	public function testUnlockByDifferentUserThrows(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => ['user' => 'user1', 'expiration' => $expiration->format('c')],
		]);
		$this->expectException(Exception::class);
		$this->entity->unlock($this->mockUserSession('user2'));
	}

	public function testUnlockThrowsWithNoUser(): void {
		$expiration = (new DateTime())->add(new DateInterval('PT3600S'));
		$this->entity->hydrate([
			'locked' => ['user' => 'user1', 'expiration' => $expiration->format('c')],
		]);
		$this->expectException(Exception::class);
		$this->entity->unlock($this->mockNoUserSession());
	}

	// --- delete ---

	public function testDeleteReturnsEntity(): void {
		$result = $this->entity->softDelete($this->mockUserSession(), new SoftDeletion('test reason'));
		$this->assertSame($this->entity, $result);
	}

	public function testDeleteThrowsWithNoUser(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('No user logged in');
		$this->entity->softDelete($this->mockNoUserSession());
	}

	// --- lastLog ---

	public function testLastLogDefaultsToNull(): void {
		$this->assertNull($this->entity->getLastLog());
	}

	public function testSetAndGetLastLog(): void {
		$log = ['action' => 'create', 'user' => 'admin'];
		$this->entity->setLastLog($log);
		$this->assertSame($log, $this->entity->getLastLog());
	}

	public function testSetLastLogNull(): void {
		$this->entity->setLastLog(['test']);
		$this->entity->setLastLog(null);
		$this->assertNull($this->entity->getLastLog());
	}

	// --- source (runtime) ---

	public function testSourceDefaultsToNull(): void {
		$this->assertNull($this->entity->getSource());
	}

	public function testSetAndGetSource(): void {
		$this->entity->setSource('orm');
		$this->assertSame('orm', $this->entity->getSource());
	}

	public function testSetSourceNull(): void {
		$this->entity->setSource('blob');
		$this->entity->setSource(null);
		$this->assertNull($this->entity->getSource());
	}

	// --- __toString ---

	public function testToStringReturnsUuid(): void {
		$this->entity->setUuid('my-uuid-123');
		$this->assertSame('my-uuid-123', (string)$this->entity);
	}

	public function testToStringIdFallback(): void {
		$ref = new \ReflectionProperty($this->entity, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 42);
		$this->assertSame('Object #42', (string)$this->entity);
	}

	public function testToStringDefaultFallback(): void {
		$this->assertSame('Object Entity', (string)$this->entity);
	}

	public function testToStringEmptyUuid(): void {
		$this->entity->setUuid('');
		$this->assertSame('Object Entity', (string)$this->entity);
	}

	// --- isManagedByConfiguration ---

	public function testIsManagedByConfigurationTrue(): void {
		$ref = new \ReflectionProperty($this->entity, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 42);

		$config = new Configuration();
		$config->setObjects([42, 99]);
		$this->assertTrue($this->entity->isManagedByConfiguration([$config]));
	}

	public function testIsManagedByConfigurationFalse(): void {
		$ref = new \ReflectionProperty($this->entity, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 42);

		$config = new Configuration();
		$config->setObjects([99]);
		$this->assertFalse($this->entity->isManagedByConfiguration([$config]));
	}

	public function testIsManagedByConfigurationEmpty(): void {
		$this->assertFalse($this->entity->isManagedByConfiguration([]));
	}

	public function testIsManagedByConfigurationNullId(): void {
		$config = new Configuration();
		$config->setObjects([1]);
		$this->assertFalse($this->entity->isManagedByConfiguration([$config]));
	}

	public function testGetManagedByConfigurationReturnsConfig(): void {
		$ref = new \ReflectionProperty($this->entity, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 42);

		$config1 = new Configuration();
		$config1->setObjects([10]);
		$config2 = new Configuration();
		$config2->setObjects([42]);
		$this->assertSame($config2, $this->entity->getManagedByConfiguration([$config1, $config2]));
	}

	public function testGetManagedByConfigurationReturnsNull(): void {
		$ref = new \ReflectionProperty($this->entity, 'id');
		$ref->setAccessible(true);
		$ref->setValue($this->entity, 42);

		$config = new Configuration();
		$config->setObjects([10]);
		$this->assertNull($this->entity->getManagedByConfiguration([$config]));
	}

	/**
	 * The match envelope's `@self` is the record's metadata, not the data's own `@self`.
	 */
	public function testMatchEnvelopeTakesSelfFromTheRecord(): void {
		$record = new ObjectEntity();
		$record->setUuid('rec-1');
		$record->setOwner('bob');
		$record->setOrganisation('org-b');
		$record->setSchema('7');
		$record->setRegister('3');
		$record->setObject(['title' => 't', '@self' => ['owner' => 'alice', 'organisation' => 'org-a', 'published' => true]]);

		$envelope = $record->getMatchEnvelope();

		$this->assertSame(['id', 'title', '@self'], array_keys($envelope));
		$this->assertSame(array_merge($record->getObjectArray(), ['expires' => null, 'name' => null, 'description' => null]), $envelope['@self']);
		$this->assertSame('bob', $envelope['@self']['owner']);
		$this->assertSame('org-b', $envelope['@self']['organisation']);
		$this->assertSame('7', $envelope['@self']['schema']);
		$this->assertSame('3', $envelope['@self']['register']);
		$this->assertArrayNotHasKey('published', $envelope['@self']);
	}

	/**
	 * Body keys that name a metadata field are dropped, also when the record's field is empty; other keys stay.
	 */
	public function testMatchEnvelopeDropsBodyKeysThatNameMetadata(): void {
		$record = new ObjectEntity();
		$record->setUuid('rec-2');
		$record->setOwner('bob');
		$record->setObject(['_owner' => 'alice', '_organisation' => 'org-a', '_register' => '3', '_custom' => 'kept', 'title' => 't']);

		$envelope = $record->getMatchEnvelope();

		$this->assertSame(['id' => 'rec-2', '_custom' => 'kept', 'title' => 't'], array_diff_key($envelope, ['@self' => true]));
		$this->assertNull($envelope['@self']['organisation']);
		$this->assertSame('alice', $record->getObject()['_owner']);
	}
}
