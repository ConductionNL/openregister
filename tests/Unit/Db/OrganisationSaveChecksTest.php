<?php

/**
 * OrganisationSaveChecks: an organisation's uuid and slug are checked, and it is stamped, before a save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationSaveChecks;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Exception\OrganisationSlugConflictException::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationSaveChecks::class)]
final class OrganisationSaveChecksTest extends TestCase {

	private const UUID = '0b5d3c1e-6a3f-4f1e-9d2a-1c2b3d4e5f60';

	/** @var array<int, array{0: string, 1: int|null}> */
	private array $uuidLookups = [];

	/**
	 * Checks whose uuid lookup records its calls and answers with the given verdict, and whose slug lookup finds nothing.
	 *
	 * @param bool $uuidTaken Whether the uuid is already in use.
	 * @param \Closure|null $findBySlug The slug lookup.
	 *
	 * @return OrganisationSaveChecks
	 */
	private function checks(bool $uuidTaken = false, ?\Closure $findBySlug = null): OrganisationSaveChecks {
		$findBySlug ??= static function (string $slug): Organisation {
			throw new DoesNotExistException('none');
		};

		return new OrganisationSaveChecks(
			$findBySlug,
			function (string $uuid, ?int $id) use ($uuidTaken): bool {
				$this->uuidLookups[] = [$uuid, $id];
				return $uuidTaken;
			}
		);
	}//end checks()

	/**
	 * A new organisation without a uuid gets a valid one and both timestamps.
	 *
	 * @return void
	 */
	public function testANewOrganisationGetsAUuidAndTimestamps(): void {
		$organisation = new Organisation();
		$organisation->setUuid('');

		$this->checks()->prepare($organisation);

		$this->assertTrue(Uuid::isValid((string)$organisation->getUuid()));
		$this->assertInstanceOf(DateTime::class, $organisation->getCreated());
		$this->assertInstanceOf(DateTime::class, $organisation->getUpdated());
		$this->assertSame([], $this->uuidLookups);
	}//end testANewOrganisationGetsAUuidAndTimestamps()

	/**
	 * An existing organisation keeps its uuid and created stamp, is checked for a uuid clash with its own id, and is touched.
	 *
	 * @return void
	 */
	public function testAnExistingOrganisationKeepsItsUuidAndCreated(): void {
		$created = new DateTime('2020-01-01');
		$organisation = new Organisation();
		$organisation->setId(7);
		$organisation->setUuid(self::UUID);
		$organisation->setCreated($created);

		$this->checks()->prepare($organisation);

		$this->assertSame(self::UUID, $organisation->getUuid());
		$this->assertSame($created, $organisation->getCreated());
		$this->assertGreaterThan($created, $organisation->getUpdated());
		$this->assertSame([[self::UUID, 7]], $this->uuidLookups);
	}//end testAnExistingOrganisationKeepsItsUuidAndCreated()

	/**
	 * A uuid that is not RFC 4122 is refused before any lookup.
	 *
	 * @return void
	 */
	public function testAMalformedUuidIsRefused(): void {
		$organisation = new Organisation();
		$organisation->setUuid('not-a-uuid');

		try {
			$this->checks()->prepare($organisation);
			$this->fail('A malformed uuid was accepted');
		} catch (Exception $e) {
			$this->assertSame('Invalid UUID format. UUID must be a valid RFC 4122 UUID.', $e->getMessage());
		}

		$this->assertSame([], $this->uuidLookups);
		$this->assertNull($organisation->getUpdated());
	}//end testAMalformedUuidIsRefused()

	/**
	 * A uuid another organisation holds is refused.
	 *
	 * @return void
	 */
	public function testATakenUuidIsRefused(): void {
		$organisation = new Organisation();
		$organisation->setUuid(self::UUID);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('UUID already exists. Please use a different UUID.');
		$this->checks(uuidTaken: true)->prepare($organisation);
	}//end testATakenUuidIsRefused()

	/**
	 * A slug nobody holds, or no slug at all, passes; the lookup is not asked for an empty slug.
	 *
	 * @return void
	 */
	public function testAFreeOrMissingSlugPasses(): void {
		$asked = [];
		$checks = $this->checks(findBySlug: static function (string $slug) use (&$asked): Organisation {
			$asked[] = $slug;
			throw new DoesNotExistException('none');
		});

		foreach ([null, '', 'conduction'] as $slug) {
			$organisation = new Organisation();
			$organisation->setSlug($slug);
			$checks->refuseTakenSlug($organisation);
		}

		$this->assertSame(['conduction'], $asked);
	}//end testAFreeOrMissingSlugPasses()

	/**
	 * A slug another organisation holds is a conflict that keeps the original failure.
	 *
	 * @return void
	 */
	public function testATakenSlugIsAConflict(): void {
		$organisation = new Organisation();
		$organisation->setSlug('conduction');
		$previous = new RuntimeException('unique violation');
		$checks = $this->checks(findBySlug: static fn (string $slug): Organisation => new Organisation());

		try {
			$checks->refuseTakenSlug($organisation, $previous);
			$this->fail('A taken slug was accepted');
		} catch (OrganisationSlugConflictException $e) {
			$this->assertSame($previous, $e->getPrevious());
			$this->assertSame('conduction', $e->getSlug());
		}
	}//end testATakenSlugIsAConflict()
}//end class
