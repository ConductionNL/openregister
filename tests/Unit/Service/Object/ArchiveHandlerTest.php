<?php

/**
 * The archive and freeze verbs: who may use them, what they write, and what
 * they refuse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ArchiveNotOfferedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\ArchiveHandler;
use OCA\OpenRegister\Service\Object\ObjectStateRequest;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Tests\Support\AuditChangeCalls;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\ArchiveHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ArchiveNotOfferedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\FreezeTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectChangeRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectStateRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectStateTransition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ArchiveHandlerTest extends TestCase {

	private const OBJ = 'obj-11111111-2222-3333-4444-555555555555';

	private MagicMapper $magic;

	private AuditTrailMapper $audit;

	private PermissionHandler $permissions;

	private IUserSession $session;

	/**
	 * Wire a handler over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->magic = $this->createMock(MagicMapper::class);
		$this->audit = $this->createMock(AuditTrailMapper::class);
		$this->permissions = $this->createMock(PermissionHandler::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->session = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($user);
	}//end setUp()

	/**
	 * The handler under test.
	 *
	 * @return ArchiveHandler The handler.
	 */
	private function handler(): ArchiveHandler {
		return new ArchiveHandler($this->permissions, $this->session, new \OCA\OpenRegister\Service\Object\ObjectChangeRecording($this->magic, $this->audit, $this->createMock(LoggerInterface::class), $this->createStub(\OCP\EventDispatcher\IEventDispatcher::class)));
	}//end handler()

	/**
	 * A plain open object.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::OBJ);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setOwner('owner-uid');
		$object->setObject(['title' => 'Bouwvergunning']);

		return $object;
	}//end object()

	/**
	 * Make the lookup resolve to this object under a schema that does or does
	 * not offer archiving.
	 *
	 * @param ObjectEntity $object The object to resolve to.
	 * @param bool $archivingEnabled Whether the schema declares the annotation.
	 *
	 * @return void
	 */
	private function resolvesTo(ObjectEntity $object, bool $archivingEnabled = true): void {
		// A REAL Schema, not a double. `isArchivingEnabled()` reads the stored
		// configuration, and `setConfiguration()` drops any key outside
		// ANNOTATION_VOCABULARY in silence — so a mocked schema would answer
		// true for an annotation the real entity cannot even keep. This is the
		// one assertion that the vocabulary entry works, and a double cannot
		// make it.
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('zaak');
		$schema->setTitle('Zaak');
		if ($archivingEnabled === true) {
			$schema->setConfiguration([Schema::ARCHIVE_ANNOTATION => ['enabled' => true]]);
		}

		$register = new Register();
		$register->setId(1);
		$register->setSlug('zaken');

		$this->magic->method('findAcrossAllSources')->willReturn(
			[
				'object' => $object,
				'register' => $register,
				'schema' => $schema,
			]
		);
	}//end resolvesTo()

	/**
	 * Make the persist step hand back whatever it was given.
	 *
	 * @return void
	 */
	private function persistsVerbatim(): void {
		$this->magic->method('updateObjectEntity')->willReturnCallback(
			static fn (ObjectEntity $entity): ObjectEntity => $entity
		);
	}//end persistsVerbatim()

	/**
	 * Archiving names the archiver, the time and the reason, and leaves the
	 * object's own data exactly as it was.
	 *
	 * @return void
	 */
	public function testArchiveWritesTheMarkerAndLeavesTheDataAlone(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);
		$this->persistsVerbatim();

		$result = $this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: 'afgehandeld', register: null, schema: null));

		$this->assertSame('anna', $result['archived']['by']);
		$this->assertSame('afgehandeld', $result['archived']['reason']);
		$this->assertNotEmpty($result['archived']['at']);
		$this->assertTrue($object->isArchived());

		// The data is what the audit trail and the versions are about, so
		// archiving must not touch it. A marker written into the object's own
		// properties would produce a new version of the data on every archive.
		// `getObject()` injects the uuid as `id`, so compare the business keys
		// rather than the whole bag.
		$data = $object->getObject();
		unset($data['id']);
		$this->assertSame(['title' => 'Bouwvergunning'], $data);
	}//end testArchiveWritesTheMarkerAndLeavesTheDataAlone()

	/**
	 * Archiving writes one audit entry, named `archive`.
	 *
	 * @return void
	 */
	public function testArchiveWritesAnAuditEntry(): void {
		$this->resolvesTo(object: $this->object());
		$this->persistsVerbatim();

		$this->audit->expects($this->once())
			->method('recordChange')
			->with(AuditChangeCalls::matching([
				$this->anything(),
				$this->anything(),
				'archive'
			]));

		$this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
	}//end testArchiveWritesAnAuditEntry()

	/**
	 * Restoring clears the marker and writes a second audit entry.
	 *
	 * @return void
	 */
	public function testUnarchiveClearsTheMarkerAndRecordsIt(): void {
		$object = $this->object();
		$object->archive(userSession: $this->session, reason: 'afgehandeld');
		$this->resolvesTo(object: $object);
		$this->persistsVerbatim();

		$this->audit->expects($this->once())
			->method('recordChange')
			->with(AuditChangeCalls::matching([$this->anything(), $this->anything(), 'unarchive']));

		$result = $this->handler()->unarchiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));

		$this->assertNull($result['archived']);
		$this->assertFalse($object->isArchived());
	}//end testUnarchiveClearsTheMarkerAndRecordsIt()

	/**
	 * Archiving an already-archived object does not rewrite who archived it.
	 *
	 * The marker exists to say who filed the record and when. A second archive
	 * that overwrote it would destroy that, and would do so silently.
	 *
	 * @return void
	 */
	public function testArchivingTwiceKeepsTheOriginalArchiver(): void {
		$object = $this->object();

		$first = $this->createMock(IUser::class);
		$first->method('getUID')->willReturn('bert');
		$firstSession = $this->createMock(IUserSession::class);
		$firstSession->method('getUser')->willReturn($first);
		$object->archive(userSession: $firstSession, reason: 'eerste');

		$this->resolvesTo(object: $object);
		$this->audit->expects($this->never())->method('recordChange');

		$result = $this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: 'tweede', register: null, schema: null));

		$this->assertSame('bert', $result['archived']['by']);
		$this->assertSame('eerste', $result['archived']['reason']);
	}//end testArchivingTwiceKeepsTheOriginalArchiver()

	/**
	 * A schema that does not declare `x-openregister-archive` refuses, and
	 * nothing is written.
	 *
	 * @return void
	 */
	public function testSchemaWithoutTheAnnotationRefuses(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object, archivingEnabled: false);
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$this->expectException(ArchiveNotOfferedException::class);

		try {
			$this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
		} finally {
			$this->assertFalse($object->isArchived());
		}
	}//end testSchemaWithoutTheAnnotationRefuses()

	/**
	 * The refusal is a 422, so a caller is told to declare the annotation
	 * rather than sent looking for a missing record.
	 *
	 * @return void
	 */
	public function testTheAnnotationRefusalCarriesFourTwentyTwo(): void {
		$this->assertSame(422, ArchiveNotOfferedException::HTTP_STATUS);
	}//end testTheAnnotationRefusalCarriesFourTwentyTwo()

	/**
	 * A caller who may read but not update cannot archive, and nothing is
	 * written.
	 *
	 * @return void
	 */
	public function testCallerWithoutUpdateCannotArchive(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);

		$this->permissions->method('checkPermission')
			->willThrowException(new NotAuthorizedException(message: 'nope'));
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$this->expectException(NotAuthorizedException::class);

		try {
			$this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
		} finally {
			$this->assertFalse($object->isArchived());
		}
	}//end testCallerWithoutUpdateCannotArchive()

	/**
	 * Another organisation reads the Default Organisation's shipped
	 * configuration, but cannot archive it, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	public function testShippedConfigurationReadFromAnotherOrganisationCannotBeArchived(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);
		$this->magic->method('readsOnlyAsShippedConfiguration')->willReturn(true);
		$this->magic->expects($this->never())->method('updateObjectEntity');
		$this->audit->expects($this->never())->method('recordChange');

		$this->expectException(NotAuthorizedException::class);

		try {
			$this->handler()->archiveWith(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
		} finally {
			$this->assertFalse($object->isArchived());
		}
	}//end testShippedConfigurationReadFromAnotherOrganisationCannotBeArchived()

	/**
	 * Another organisation cannot freeze the Default Organisation's shipped
	 * configuration either: every verb goes through the same gate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	public function testShippedConfigurationReadFromAnotherOrganisationCannotBeFrozen(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);
		$this->magic->method('readsOnlyAsShippedConfiguration')->willReturn(true);
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$this->expectException(NotAuthorizedException::class);

		try {
			$this->handler()->freeze(request: new ObjectStateRequest(identifier: self::OBJ, reason: 'bezwaar', register: null, schema: null));
		} finally {
			$this->assertFalse($object->isFrozen());
		}
	}//end testShippedConfigurationReadFromAnotherOrganisationCannotBeFrozen()

	/**
	 * Undoing an archive of a row another organisation only reads as shipped configuration is refused, and the row stays archived.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#scenario-an-archive-or-freeze-stays-with-the-default-organisation
	 */
	public function testShippedConfigurationReadFromAnotherOrganisationCannotBeUnarchived(): void {
		$object = $this->object();
		$object->archive(userSession: $this->session, reason: 'afgehandeld');
		$this->resolvesTo(object: $object);
		$this->magic->method('readsOnlyAsShippedConfiguration')->willReturn(true);
		$this->magic->expects($this->never())->method('updateObjectEntity');
		$this->audit->expects($this->never())->method('recordChange');

		$this->expectException(NotAuthorizedException::class);

		try {
			$this->handler()->unarchiveWith(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
		} finally {
			$this->assertTrue($object->isArchived());
		}
	}//end testShippedConfigurationReadFromAnotherOrganisationCannotBeUnarchived()

	/**
	 * Unfreezing a row another organisation only reads as shipped configuration is refused, and the row stays frozen.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#scenario-an-archive-or-freeze-stays-with-the-default-organisation
	 */
	public function testShippedConfigurationReadFromAnotherOrganisationCannotBeUnfrozen(): void {
		$object = $this->object();
		$object->freeze(userSession: $this->session, reason: 'bezwaar');
		$this->resolvesTo(object: $object);
		$this->magic->method('readsOnlyAsShippedConfiguration')->willReturn(true);
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$this->expectException(NotAuthorizedException::class);

		try {
			$this->handler()->unfreezeWith(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
		} finally {
			$this->assertTrue($object->isFrozen());
		}
	}//end testShippedConfigurationReadFromAnotherOrganisationCannotBeUnfrozen()

	/**
	 * The gate asks for `update`, not `delete`.
	 *
	 * Archiving is not a step towards deletion, and a gate that asked for
	 * `delete` would mean the people who finish a case are exactly the people
	 * who cannot file it (ADR-010). Asserting the action NAME because that is
	 * the thing a later refactor can silently change.
	 *
	 * @return void
	 */
	public function testTheGateAsksForUpdate(): void {
		$this->resolvesTo(object: $this->object());
		$this->persistsVerbatim();

		$this->permissions->expects($this->once())
			->method('checkPermission')
			->with(
				$this->anything(),
				'update',
				$this->anything(),
				$this->anything()
			);

		$this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
	}//end testTheGateAsksForUpdate()

	/**
	 * Freezing writes its own marker, and a lifecycle state that declared the
	 * freeze is named on it.
	 *
	 * @return void
	 */
	public function testFreezeWritesItsOwnMarkerAndNamesTheState(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);
		$this->persistsVerbatim();

		$result = $this->handler()->freeze(request: new ObjectStateRequest(identifier: self::OBJ, reason: 'bezwaar', register: null, schema: null), state: 'in_bezwaar');

		$this->assertSame('anna', $result['frozen']['by']);
		$this->assertSame('in_bezwaar', $result['frozen']['state']);
		$this->assertTrue($object->isFrozen());

		// Frozen is not archived. The whole reason they are two markers is that
		// a frozen object stays in the working views and an archived one does
		// not; a freeze that also set the archive marker would hide a zaak in
		// bezwaar from the list it has to stay on.
		$this->assertFalse($object->isArchived());
	}//end testFreezeWritesItsOwnMarkerAndNamesTheState()

	/**
	 * An object in another register cannot be archived through this one's url.
	 *
	 * `findAcrossAllSources()` resolves a uuid wherever it lives, which is
	 * right for a lookup and wrong for an authorization boundary. Without the
	 * scope check the `update` gate would be asked about the wrong schema, and
	 * an object would be archivable from an address it is not at.
	 *
	 * @return void
	 */
	public function testAnObjectInAnotherRegisterIsNotFound(): void {
		$object = $this->object();
		$this->resolvesTo(object: $object);
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$this->expectException(DoesNotExistException::class);

		try {
			$this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: '99', schema: null));
		} finally {
			$this->assertFalse($object->isArchived());
		}
	}//end testAnObjectInAnotherRegisterIsNotFound()

	/**
	 * The scope accepts both spellings the routes allow.
	 *
	 * The control for the test above: a check that refused everything would
	 * pass it and break every real call. `/api/objects/1/2/...` and
	 * `/api/objects/zaken/zaak/...` reach the same place, so both must pass.
	 *
	 * @param string $register The register as the url spells it.
	 * @param string $schema The schema as the url spells it.
	 *
	 * @return void
	 */
	#[DataProvider('routeSpellings')]
	public function testBothRouteSpellingsAreInScope(string $register, string $schema): void {
		$this->resolvesTo(object: $this->object());
		$this->persistsVerbatim();

		$result = $this->handler()->archiveWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: $register, schema: $schema));

		$this->assertSame('anna', $result['archived']['by']);
	}//end testBothRouteSpellingsAreInScope()

	/**
	 * The two ways a route names a register and a schema.
	 *
	 * @return array<string, array{0: string, 1: string}> The cases.
	 */
	public static function routeSpellings(): array {
		return [
			'by id' => ['1', '2'],
			'by slug' => ['zaken', 'zaak'],
		];
	}//end routeSpellings()

	/**
	 * Unfreezing clears the freeze and records it.
	 *
	 * @return void
	 */
	public function testUnfreezeClearsTheMarker(): void {
		$object = $this->object();
		$object->freeze(userSession: $this->session, reason: 'bezwaar');
		$this->resolvesTo(object: $object);
		$this->persistsVerbatim();

		$this->audit->expects($this->once())
			->method('recordChange')
			->with(AuditChangeCalls::matching([$this->anything(), $this->anything(), 'unfreeze']));

		$result = $this->handler()->unfreezeWith(new \OCA\OpenRegister\Service\Object\ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));

		$this->assertNull($result['frozen']);
		$this->assertFalse($object->isFrozen());
	}//end testUnfreezeClearsTheMarker()
	/**
	 * The clearing verbs and a repeated freeze change nothing and write nothing
	 * when the object is already in the state asked for.
	 *
	 * @return void
	 */
	public function testAVerbOnAnObjectAlreadyInThatStateWritesNothing(): void {
		$object = $this->object();
		$object->freeze(userSession: $this->session, reason: 'bezwaar');
		$frozen = $object->getFrozen();
		$this->resolvesTo(object: $object);
		$this->magic->expects($this->never())->method('updateObjectEntity');
		$this->audit->expects($this->never())->method('recordChange');
		$request = new ObjectStateRequest(identifier: self::OBJ, reason: 'nogmaals', register: null, schema: null);

		$this->assertSame(['uuid' => self::OBJ, 'archived' => null], $this->handler()->unarchiveWith($request));
		$this->assertSame(['uuid' => self::OBJ, 'frozen' => $frozen], $this->handler()->freeze($request, 'besloten'));
	}//end testAVerbOnAnObjectAlreadyInThatStateWritesNothing()

	/**
	 * Unfreezing an object that is not frozen answers null and writes nothing.
	 *
	 * @return void
	 */
	public function testUnfreezingAnOpenObjectWritesNothing(): void {
		$this->resolvesTo(object: $this->object());
		$this->magic->expects($this->never())->method('updateObjectEntity');

		$result = $this->handler()->unfreezeWith(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));

		$this->assertSame(['uuid' => self::OBJ, 'frozen' => null], $result);
	}//end testUnfreezingAnOpenObjectWritesNothing()

	/**
	 * An object in another schema than the url names is not found there, and the message names the schema.
	 *
	 * @return void
	 */
	public function testAnObjectInAnotherSchemaIsNotFoundThere(): void {
		$this->resolvesTo(object: $this->object());

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('Object "' . self::OBJ . '" is not in schema "melding".');

		$this->handler()->freeze(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: 'zaken', schema: 'melding'));
	}//end testAnObjectInAnotherSchemaIsNotFoundThere()

	/**
	 * An object whose schema cannot be resolved cannot be archived.
	 *
	 * @return void
	 */
	public function testAnUnresolvedSchemaRefuses(): void {
		$this->magic->method('findAcrossAllSources')->willReturn(['object' => $this->object(), 'register' => new Register(), 'schema' => null]);

		$this->expectException(ArchiveNotOfferedException::class);
		$this->expectExceptionMessage('its register and schema could not be resolved');

		$this->handler()->archiveWith(new ObjectStateRequest(identifier: self::OBJ, reason: null, register: null, schema: null));
	}//end testAnUnresolvedSchemaRefuses()
}//end class
