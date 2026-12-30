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
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$mapper->method('findAll')->willReturnCallback(
			fn (...$args): array => (($args[7] ?? true) === false) ? $all : $active
		);
		$organisations = null;
		if ($members !== null) {
			$organisations = $this->createMock(originalClassName: ActiveOrganisationReaderInterface::class);
			$organisations->method('memberOrganisationUuids')->willReturn($members);
		}

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$config->method('getAppValue')->willReturn('');
		$preferences = new NotificationPreferenceService(config: $config, schemaMapper: $mapper, logger: $this->createMock(originalClassName: LoggerInterface::class));

		return new EffectivePreferenceListing(schemaMapper: $mapper, preferences: $preferences, organisations: $organisations);
	}

	public function testTheHighestVersionOfASlugIsListedOnce(): void {
		$listing = $this->listing(active: [$this->schema(id: 1, slug: 'melding', version: '1.0.0'), $this->schema(id: 2, slug: 'melding', version: '2.0.0')]);

		$schemas = $listing->schemas();

		$this->assertCount(expectedCount: 1, haystack: $schemas);
		$this->assertSame(expected: 2, actual: $schemas[0]->getId());
	}

	public function testTheActiveOrganisationsCopyWinsOverANewerOneElsewhere(): void {
		$active = $this->schema(id: 1, slug: 'melding', version: '1.0.0', organisation: 'org-a');
		$other = $this->schema(id: 2, slug: 'melding', version: '3.0.0', organisation: 'org-b');

		$schemas = $this->listing(active: [$active], all: [$active, $other], members: ['org-a', 'org-b'])->schemas();

		$this->assertCount(expectedCount: 1, haystack: $schemas);
		$this->assertSame(expected: 1, actual: $schemas[0]->getId());
	}

	public function testOnlyTheReadersOwnOrganisationsAreAdded(): void {
		$mine = $this->schema(id: 2, slug: 'zaak', version: '1.0.0', organisation: 'org-b');
		$foreign = $this->schema(id: 3, slug: 'factuur', version: '1.0.0', organisation: 'org-x');
		$unowned = $this->schema(id: 4, slug: 'taak');

		$schemas = $this->listing(active: [], all: [$mine, $foreign, $unowned], members: ['org-b'])->schemas();

		$this->assertSame(expected: [2, 4], actual: array_map(fn (Schema $schema): int => $schema->getId(), $schemas));
	}

	public function testWithoutAMembershipReaderOnlyTheActiveSchemasAreListed(): void {
		$schemas = $this->listing(active: [$this->schema(id: 1, slug: 'melding')], all: [$this->schema(id: 5, slug: 'zaak')])->schemas();

		$this->assertSame(expected: [1], actual: array_map(fn (Schema $schema): int => $schema->getId(), $schemas));
	}

	public function testEveryDeclaredNotificationBecomesOneEntry(): void {
		$schema = $this->schema(id: 1, slug: 'melding', notifications: [
			'created' => ['enabled' => false, 'channels' => ['email']],
			'broken' => 'not a map',
			'closed' => [],
		]);
		$listing = $this->listing(active: [$schema]);

		$entries = $listing->entries(schemas: [$schema], reader: self::READER);

		$this->assertSame(expected: ['created', 'closed'], actual: array_column($entries, 'notification'));
		$this->assertSame(expected: 'melding', actual: $entries[0]['schema']);
		$this->assertSame(expected: 'Melding', actual: $entries[0]['schemaTitle']);
		$this->assertSame(expected: 'pipelinq', actual: $entries[0]['application']);
		$this->assertFalse(condition: $entries[0]['enabled']);
		$this->assertSame(expected: ['email'], actual: $entries[0]['channels']);
		$this->assertSame(expected: ['email'], actual: $entries[0]['availableChannels']);
		$this->assertSame(expected: 'schema-default', actual: $entries[0]['source']);
		$this->assertTrue(condition: $entries[1]['enabled']);
	}

	public function testASchemaWithoutNotificationsGivesNoEntries(): void {
		$schema = $this->schema(id: 1, slug: 'melding');

		$this->assertSame(expected: [], actual: $this->listing(active: [$schema])->entries(schemas: [$schema], reader: self::READER));
	}

	public function testSchemasOrNoneListsTheSchemasWhenTheyCanBeRead(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$schemas = $this->listing(active: [$this->schema(id: 1, slug: 'melding')])->schemasOrNone(logger: $logger);

		$this->assertCount(expectedCount: 1, haystack: $schemas);
		$this->assertSame(expected: 'melding', actual: $schemas[0]->getSlug());
	}

	public function testSchemasOrNoneLogsAFailedEnumerationAndListsNothing(): void {
		$mapper = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$mapper->method('findAll')->willThrowException(new \RuntimeException('database gone'));
		$preferences = new NotificationPreferenceService(config: $this->createMock(originalClassName: IConfig::class), schemaMapper: $mapper, logger: $this->createMock(originalClassName: LoggerInterface::class));
		$listing = new EffectivePreferenceListing(schemaMapper: $mapper, preferences: $preferences);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[NotificationPreferenceService] schema enumeration failed: database gone');

		$this->assertSame(expected: [], actual: $listing->schemasOrNone(logger: $logger));
	}
}
