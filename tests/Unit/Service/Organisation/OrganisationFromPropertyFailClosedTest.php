<?php

/**
 * OrganisationFromProperty when its collaborators fail or are absent: it refuses rather than guesses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\OrganisationFromPropertyException;
use OCA\OpenRegister\Service\Organisation\OrganisationAnnotation;
use OCA\OpenRegister\Service\Organisation\OrganisationFromProperty;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * A membership or session question that throws counts as "no"; reference values are read through.
 */
#[CoversClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[CoversClass(\OCA\OpenRegister\Exception\OrganisationFromPropertyException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
final class OrganisationFromPropertyFailClosedTest extends TestCase {

	/**
	 * The organisation the property names.
	 *
	 * @var string
	 */
	private const NAMED = 'org-omgevingsdienst-voorbeeld';

	/**
	 * The organisation service double.
	 *
	 * @var OrganisationServiceInterface&MockObject
	 */
	private OrganisationServiceInterface $organisations;

	/**
	 * Set up an organisation service in which NAMED exists.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->organisations = $this->createMock(OrganisationServiceInterface::class);
		$this->organisations->method('findContextOrganisation')->willReturnCallback(
			static function (string $uuid): ?Organisation {
				if ($uuid !== self::NAMED) {
					return null;
				}

				$organisation = new Organisation();
				$organisation->setUuid($uuid);

				return $organisation;
			}
		);
	}//end setUp()

	/**
	 * A schema declaring that `organization` decides the organisation.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['organization' => ['type' => 'string']]);
		$schema->setConfiguration(
			[OrganisationAnnotation::ANNOTATION => [OrganisationAnnotation::FROM_PROPERTY => 'organization']]
		);

		return $schema;
	}//end schema()

	/**
	 * An object with the given data and no stored organisation.
	 *
	 * @param array<string, mixed> $data The object's own values.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('22222222-2222-4222-8222-222222222222');
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * A session whose getUser() answers the given user, or throws.
	 *
	 * @param IUser|RuntimeException|null $user The user, null for none, or what getUser() throws.
	 *
	 * @return IUserSession The session.
	 */
	private function session(IUser|RuntimeException|null $user): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($user instanceof RuntimeException) {
			$session->method('getUser')->willThrowException($user);
		} else {
			$session->method('getUser')->willReturn($user);
		}

		return $session;
	}//end session()

	/**
	 * A signed-in officer.
	 *
	 * @return IUser The user.
	 */
	private function officer(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');

		return $user;
	}//end officer()

	/**
	 * With nothing on the entity and nothing the save would stamp, an empty property stays empty.
	 *
	 * @return void
	 */
	public function testAnEmptyPropertyStaysEmptyWhenNothingWouldBeStamped(): void {
		$this->organisations->method('getOrganisationForNewEntity')->willReturn(null);
		$object = $this->object(data: ['title' => 'Vergunning']);

		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $this->session(user: $this->officer())))
			->apply(object: $object, schema: $this->schema(), selfData: []);

		$this->assertArrayNotHasKey('organization', $object->getObject());
		$this->assertNull($object->getOrganisation());
	}//end testAnEmptyPropertyStaysEmptyWhenNothingWouldBeStamped()

	/**
	 * A membership check that throws counts as "not a member": the write is refused, not scoped on a guess.
	 *
	 * @return void
	 */
	public function testAThrowingMembershipCheckRefuses(): void {
		$this->organisations->method('hasAccessToOrganisation')->willThrowException(new RuntimeException('cache down'));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		$this->expectException(OrganisationFromPropertyException::class);

		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $this->session(user: $this->officer()), groupManager: $groups))
			->apply(object: $this->object(data: ['organization' => self::NAMED]), schema: $this->schema(), selfData: []);
	}//end testAThrowingMembershipCheckRefuses()

	/**
	 * A session that throws is neither a trusted system caller nor an administrator; membership decides.
	 *
	 * @return void
	 */
	public function testAThrowingSessionFallsBackToMembership(): void {
		$this->organisations->expects($this->once())->method('hasAccessToOrganisation')->with(self::NAMED)->willReturn(true);
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$object = $this->object(data: ['organization' => self::NAMED]);

		$session = $this->session(user: new RuntimeException('no session'));
		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $session, groupManager: $groups))
			->apply(object: $object, schema: $this->schema(), selfData: []);

		$this->assertSame(self::NAMED, $object->getOrganisation());
	}//end testAThrowingSessionFallsBackToMembership()

	/**
	 * An administrator check that throws counts as "not an administrator"; a non-member is then refused.
	 *
	 * @return void
	 */
	public function testAThrowingAdminCheckIsNotAnAdministrator(): void {
		$this->organisations->method('hasAccessToOrganisation')->willReturn(false);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willThrowException(new RuntimeException('ldap down'));

		$this->expectException(OrganisationFromPropertyException::class);

		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $this->session(user: $this->officer()), groupManager: $groups))
			->apply(object: $this->object(data: ['organization' => self::NAMED]), schema: $this->schema(), selfData: []);
	}//end testAThrowingAdminCheckIsNotAnAdministrator()

	/**
	 * Without a group manager nobody is an administrator; a non-member is refused.
	 *
	 * @return void
	 */
	public function testWithoutAGroupManagerNobodyIsAnAdministrator(): void {
		$this->organisations->method('hasAccessToOrganisation')->willReturn(false);

		$this->expectException(OrganisationFromPropertyException::class);

		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $this->session(user: $this->officer())))
			->apply(object: $this->object(data: ['organization' => self::NAMED]), schema: $this->schema(), selfData: []);
	}//end testWithoutAGroupManagerNobodyIsAnAdministrator()

	/**
	 * The unmodified class reads PHPUnit's own run as the command line: a sessionless save is a system save.
	 *
	 * @return void
	 */
	public function testASessionlessRunOnTheRealCommandLineIsTrusted(): void {
		$this->organisations->expects($this->never())->method('hasAccessToOrganisation');
		$object = $this->object(data: ['organization' => self::NAMED]);

		(new OrganisationFromProperty(organisations: $this->organisations, userSession: $this->session(user: null)))
			->apply(object: $object, schema: $this->schema(), selfData: []);

		$this->assertSame(self::NAMED, $object->getOrganisation());
	}//end testASessionlessRunOnTheRealCommandLineIsTrusted()

	/**
	 * A reference given as an object (decoded JSON) is read through its uuid.
	 *
	 * @return void
	 */
	public function testAnObjectReferenceIsReadThroughItsUuid(): void {
		$reference = new stdClass();
		$reference->uuid = self::NAMED;

		$this->assertSame(
			self::NAMED,
			OrganisationFromProperty::named(object: $this->object(data: ['organization' => $reference]), property: 'organization')
		);
	}//end testAnObjectReferenceIsReadThroughItsUuid()

	/**
	 * A reference whose uuid or id is itself a structure names no organisation.
	 *
	 * @return void
	 */
	public function testANestedStructureInsteadOfAUuidNamesNothing(): void {
		$this->assertNull(
			OrganisationFromProperty::named(object: $this->object(data: ['organization' => ['uuid' => ['value' => self::NAMED]]]), property: 'organization')
		);
		$this->assertNull(
			OrganisationFromProperty::named(object: $this->object(data: ['organization' => ['id' => new stdClass()]]), property: 'organization')
		);
	}//end testANestedStructureInsteadOfAUuidNamesNothing()
}//end class
