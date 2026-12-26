<?php

/**
 * Tests for OrganisationSaveChecks, the checks and stamps an organisation gets before it is saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationSaveChecks;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * A new organisation gets a uuid and timestamps; a bad or taken uuid and a taken slug are refused.
 */
final class OrganisationSaveChecksTest extends TestCase {

	/**
	 * Checks whose slug lookup finds nothing and whose uuid lookup reports the given answer.
	 *
	 * @param bool $uuidTaken What the uuid lookup answers.
	 *
	 * @return OrganisationSaveChecks The checks.
	 */
	private function checks(bool $uuidTaken=false): OrganisationSaveChecks {
		return new OrganisationSaveChecks(
			findBySlug: static function (string $slug): Organisation {
				throw new DoesNotExistException(msg: 'none');
			},
			uuidExists: static fn (string $uuid, ?int $id): bool => $uuidTaken
		);
	}//end checks()

	/**
	 * An organisation without a uuid gets a valid v4 uuid and both timestamps.
	 *
	 * @return void
	 */
	public function testNewOrganisationGetsUuidAndTimestamps(): void {
		$organisation = new Organisation();

		$this->checks()->prepare(organisation: $organisation);

		self::assertTrue(condition: Uuid::isValid(uuid: (string)$organisation->getUuid()));
		self::assertInstanceOf(expected: DateTime::class, actual: $organisation->getCreated());
		self::assertInstanceOf(expected: DateTime::class, actual: $organisation->getUpdated());
	}//end testNewOrganisationGetsUuidAndTimestamps()

	/**
	 * A stored organisation keeps its uuid and its created time; only updated is stamped.
	 *
	 * @return void
	 */
	public function testStoredOrganisationKeepsUuidAndCreated(): void {
		$uuid         = Uuid::v4()->toRfc4122();
		$organisation = new Organisation();
		$organisation->setId(7);
		$organisation->setUuid($uuid);

		$this->checks()->prepare(organisation: $organisation);

		self::assertSame(expected: $uuid, actual: $organisation->getUuid());
		self::assertNull(actual: $organisation->getCreated());
		self::assertInstanceOf(expected: DateTime::class, actual: $organisation->getUpdated());
	}//end testStoredOrganisationKeepsUuidAndCreated()

	/**
	 * A uuid that is not RFC 4122 is refused.
	 *
	 * @return void
	 */
	public function testMalformedUuidIsRefused(): void {
		$organisation = new Organisation();
		$organisation->setUuid('not-a-uuid');

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'Invalid UUID format');
		$this->checks()->prepare(organisation: $organisation);
	}//end testMalformedUuidIsRefused()

	/**
	 * A uuid another organisation already has is refused.
	 *
	 * @return void
	 */
	public function testTakenUuidIsRefused(): void {
		$organisation = new Organisation();
		$organisation->setUuid(Uuid::v4()->toRfc4122());

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'UUID already exists');
		$this->checks(uuidTaken: true)->prepare(organisation: $organisation);
	}//end testTakenUuidIsRefused()

	/**
	 * A slug no other organisation has passes; a blank slug is not looked up at all.
	 *
	 * @return void
	 */
	public function testFreeOrBlankSlugPasses(): void {
		$organisation = new Organisation();
		$organisation->setSlug('free-slug');
		$this->checks()->refuseTakenSlug(organisation: $organisation);

		$blank  = new Organisation();
		$blank->setSlug('');
		$checks = new OrganisationSaveChecks(
			findBySlug: function (string $slug): Organisation {
				self::fail(message: 'A blank slug is looked up.');
			},
			uuidExists: static fn (string $uuid, ?int $id): bool => false
		);
		$checks->refuseTakenSlug(organisation: $blank);

		self::assertSame(expected: 'free-slug', actual: $organisation->getSlug());
	}//end testFreeOrBlankSlugPasses()

	/**
	 * A slug another organisation already has is refused with the slug and the earlier exception.
	 *
	 * @return void
	 */
	public function testTakenSlugIsRefused(): void {
		$organisation = new Organisation();
		$organisation->setSlug('taken');
		$previous = new Exception(message: 'unique violation');
		$checks   = new OrganisationSaveChecks(
			findBySlug: static fn (string $slug): Organisation => new Organisation(),
			uuidExists: static fn (string $uuid, ?int $id): bool => false
		);

		try {
			$checks->refuseTakenSlug(organisation: $organisation, previous: $previous);
			self::fail(message: 'A taken slug was accepted.');
		} catch (OrganisationSlugConflictException $e) {
			self::assertSame(expected: 'taken', actual: $e->getSlug());
			self::assertSame(expected: $previous, actual: $e->getPrevious());
		}
	}//end testTakenSlugIsRefused()
}//end class
