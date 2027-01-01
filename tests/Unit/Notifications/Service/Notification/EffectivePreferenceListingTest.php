<?php

/**
 * Unit tests for EffectivePreferenceListing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\EffectivePreferenceListing;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableNotificationSchemas;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One schema per owning app and slug, the active organisation's copy first,
 * the reader's other organisations included, and one entry per declared
 * notification.
 */
class EffectivePreferenceListingTest extends TestCase {
	private const READER = ['userId' => 'anna', 'scopes' => [], 'groupIds' => []];

	private function schema(int $id, string $slug, string $version = '1.0.0', ?string $organisation = null, ?array $notifications = null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setTitle(ucfirst($slug));
		$schema->setVersion($version);
		$schema->setApplication('pipelinq');
		$schema->setOrganisation($organisation);
		if ($notifications !== null) {
			$schema->setConfiguration(['x-openregister-notifications' => $notifications]);
		}

		return $schema;
	}

	/**
	 * @param array<int, Schema> $active What the active organisation reads.
	 * @param array<int, Schema> $all Every row, multitenancy off.
	 * @param array<int, string> $members The reader's organisation uuids; null for no reader.
	 */
	private function listing(array $active, array $all = [], ?array $members = null): EffectivePreferenceListing {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAll')->willReturnCallback(
			fn (...$args): array => (($args[7] ?? true) === false) ? $all : $active
		);
		$organisations = null;
		if ($members !== null) {
			$organisations = $this->createMock(ActiveOrganisationReaderInterface::class);
			$organisations->method('memberOrganisationUuids')->willReturn($members);
		}

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$config->method('getAppValue')->willReturn('');
		$preferences = new NotificationPreferenceService($config, new ReadableNotificationSchemas($mapper), $this->createMock(LoggerInterface::class));

		return new EffectivePreferenceListing(schemas: new ReadableNotificationSchemas(schemaMapper: $mapper, organisations: $organisations), preferences: $preferences);
	}

	public function testTheHighestVersionOfASlugIsListedOnce(): void {
		$listing = $this->listing(active: [$this->schema(1, 'melding', '1.0.0'), $this->schema(2, 'melding', '2.0.0')]);

		$schemas = $listing->schemas();

		$this->assertCount(1, $schemas);
		$this->assertSame(2, $schemas[0]->getId());
	}

	public function testTheActiveOrganisationsCopyWinsOverANewerOneElsewhere(): void {
		$active = $this->schema(1, 'melding', '1.0.0', 'org-a');
		$other = $this->schema(2, 'melding', '3.0.0', 'org-b');

		$schemas = $this->listing(active: [$active], all: [$active, $other], members: ['org-a', 'org-b'])->schemas();

		$this->assertCount(1, $schemas);
		$this->assertSame(1, $schemas[0]->getId());
	}

	public function testOnlyTheReadersOwnOrganisationsAreAdded(): void {
		$mine = $this->schema(2, 'zaak', '1.0.0', 'org-b');
		$foreign = $this->schema(3, 'factuur', '1.0.0', 'org-x');
		$unowned = $this->schema(4, 'taak');

		$schemas = $this->listing(active: [], all: [$mine, $foreign, $unowned], members: ['org-b'])->schemas();

		$this->assertSame([2, 4], array_map(fn (Schema $schema): int => $schema->getId(), $schemas));
	}

	public function testWithoutAMembershipReaderOnlyTheActiveSchemasAreListed(): void {
		$schemas = $this->listing(active: [$this->schema(1, 'melding')], all: [$this->schema(5, 'zaak')])->schemas();

		$this->assertSame([1], array_map(fn (Schema $schema): int => $schema->getId(), $schemas));
	}

	public function testEveryDeclaredNotificationBecomesOneEntry(): void {
		$schema = $this->schema(1, 'melding', notifications: [
			'created' => ['enabled' => false, 'channels' => ['email']],
			'broken' => 'not a map',
			'closed' => [],
		]);
		$listing = $this->listing(active: [$schema]);

		$entries = $listing->entries(schemas: [$schema], reader: self::READER);

		$this->assertSame(['created', 'closed'], array_column($entries, 'notification'));
		$this->assertSame('melding', $entries[0]['schema']);
		$this->assertSame('Melding', $entries[0]['schemaTitle']);
		$this->assertSame('pipelinq', $entries[0]['application']);
		$this->assertFalse($entries[0]['enabled']);
		$this->assertSame(['email'], $entries[0]['channels']);
		$this->assertSame(['email'], $entries[0]['availableChannels']);
		$this->assertSame('schema-default', $entries[0]['source']);
		$this->assertTrue($entries[1]['enabled']);
	}

	public function testASchemaWithoutNotificationsGivesNoEntries(): void {
		$schema = $this->schema(1, 'melding');

		$this->assertSame([], $this->listing(active: [$schema])->entries(schemas: [$schema], reader: self::READER));
	}

	public function testSchemasOrNoneListsTheSchemasWhenTheyCanBeRead(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$schemas = $this->listing(active: [$this->schema(1, 'melding')])->schemasOrNone(logger: $logger);

		$this->assertCount(1, $schemas);
		$this->assertSame('melding', $schemas[0]->getSlug());
	}

	public function testSchemasOrNoneLogsAFailedEnumerationAndListsNothing(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAll')->willThrowException(new \RuntimeException('database gone'));
		$preferences = new NotificationPreferenceService($this->createMock(IConfig::class), new ReadableNotificationSchemas($mapper), $this->createMock(LoggerInterface::class));
		$listing = new EffectivePreferenceListing(schemas: new ReadableNotificationSchemas(schemaMapper: $mapper), preferences: $preferences);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[NotificationPreferenceService] schema enumeration failed: database gone');

		$this->assertSame([], $listing->schemasOrNone(logger: $logger));
	}
}
