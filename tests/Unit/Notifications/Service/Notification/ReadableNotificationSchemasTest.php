<?php

/**
 * ReadableNotificationSchemas: the active organisation's schemas and those of the reader's other organisations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableNotificationSchemas;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReadableNotificationSchemas::class)]
#[UsesClass(Schema::class)]
final class ReadableNotificationSchemasTest extends TestCase {

	/**
	 * A schema with this id and owning organisation.
	 *
	 * @param int         $id           The id.
	 * @param string|null $organisation The owning organisation's uuid.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, ?string $organisation): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setOrganisation($organisation);

		return $schema;
	}//end schema()

	/**
	 * Without a membership reader only the active organisation's schemas are read, and each is an active id.
	 *
	 * @return void
	 */
	public function testWithoutMembershipsOnlyTheActiveOrganisationsSchemasAreRead(): void {
		$active = [self::schema(1, 'org-a'), self::schema(2, 'org-a')];
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->expects($this->once())->method('findAll')->willReturn($active);

		$this->assertSame(['schemas' => $active, 'activeIds' => [1 => true, 2 => true]], (new ReadableNotificationSchemas($mapper))->read());
	}//end testWithoutMembershipsOnlyTheActiveOrganisationsSchemasAreRead()

	/**
	 * A member's other organisations add their schemas and the unowned ones, never another
	 * organisation's; the added rows are not active ids.
	 *
	 * @return void
	 */
	public function testAMembersOtherOrganisationsAddTheirSchemas(): void {
		$active   = [self::schema(1, 'org-a')];
		$member   = self::schema(5, 'org-b');
		$unowned  = self::schema(6, null);
		$stranger = self::schema(7, 'org-x');
		$mapper   = $this->createMock(SchemaMapper::class);
		// First the active organisation's (multitenancy on), then every tenant's to pick the member rows from.
		$mapper->expects($this->exactly(2))->method('findAll')->willReturnOnConsecutiveCalls($active, [$member, $unowned, $stranger]);
		$organisations = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisations->method('memberOrganisationUuids')->willReturn(['org-b']);

		$read = (new ReadableNotificationSchemas($mapper, $organisations))->read();

		$this->assertSame([1 => true], $read['activeIds']);
		$this->assertSame([$active[0], $member, $unowned], $read['schemas']);
	}//end testAMembersOtherOrganisationsAddTheirSchemas()

	/**
	 * A reader with no memberships adds nothing, and a failing read is left to the caller.
	 *
	 * @return void
	 */
	public function testNoMembershipsAddNothingAndAFailureIsThrown(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->expects($this->once())->method('findAll')->willReturn([]);
		$organisations = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisations->method('memberOrganisationUuids')->willReturn([]);
		$this->assertSame(['schemas' => [], 'activeIds' => []], (new ReadableNotificationSchemas($mapper, $organisations))->read());

		$failing = $this->createMock(SchemaMapper::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('database down'));
		$this->expectException(RuntimeException::class);
		(new ReadableNotificationSchemas($failing))->read();
	}//end testNoMembershipsAddNothingAndAFailureIsThrown()
}//end class
