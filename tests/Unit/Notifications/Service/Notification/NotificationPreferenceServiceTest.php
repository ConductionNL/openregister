<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;
use OCA\OpenRegister\Kernel\Contracts\PreferenceWrite;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceKeys;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableNotificationSchemas;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the override-only preference model: zero-migration fall-through to
 * the schema default, per-user isolation, channel narrowing, and clear-on-reset.
 */
class NotificationPreferenceServiceTest extends TestCase {
	private IConfig&MockObject $config;
	private SchemaMapper&MockObject $schemaMapper;
	private LoggerInterface&MockObject $logger;
	private NotificationPreferenceService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new NotificationPreferenceService(
			$this->config,
			new ReadableNotificationSchemas($this->schemaMapper),
			$this->logger
		);
	}

	public function testConfigKeyShape(): void {
		$this->assertSame(
			'notification_pref/meldingen/object_created',
			(new NotificationPreferenceKeys())->configKey('meldingen', 'object_created')
		);
	}

	/**
	 * Phase-0 regression: a natural (slug, key) pair that fits in the 64-char
	 * oc_preferences.configkey column must be returned UNCHANGED so every
	 * already-stored preference keeps resolving (full backward compatibility).
	 */
	public function testConfigKeyUnchangedWhenItFitsTheColumn(): void {
		$key = (new NotificationPreferenceKeys())->configKey('meldingen', 'object_created');
		$this->assertLessThanOrEqual(64, strlen($key));
		$this->assertSame('notification_pref/meldingen/object_created', $key);
	}

	/**
	 * Phase-0 regression: a (slug, key) pair that overflows the 64-char column
	 * (e.g. the system schema `openregister_configuration` +
	 * `configuration-changed` = 66 chars) must be deterministically compressed
	 * to a stable <=64-char key instead of letting NC throw
	 * "for key is too long (64)".
	 */
	public function testConfigKeyCompressesWhenOverSixtyFourChars(): void {
		$slug = 'openregister_configuration';
		$note = 'configuration-changed';

		// Sanity: the natural key really does overflow.
		$natural = 'notification_pref/' . $slug . '/' . $note;
		$this->assertGreaterThan(64, strlen($natural));

		$key = (new NotificationPreferenceKeys())->configKey($slug, $note);

		// Compressed key fits the column.
		$this->assertLessThanOrEqual(64, strlen($key));
		// Still namespaced under the readable prefix.
		$this->assertStringStartsWith('notification_pref/', $key);
		// Carries the stable 16-char hash separator so distinct pairs never collide.
		$this->assertStringContainsString('~', $key);
	}

	/**
	 * Phase-0 regression: the compression is deterministic (same pair -> same
	 * key) and collision-resistant (distinct pairs -> distinct keys), so a
	 * stored override is always found again.
	 */
	public function testConfigKeyCompressionIsDeterministicAndDistinct(): void {
		$a1 = (new NotificationPreferenceKeys())->configKey('openregister_configuration', 'configuration-changed');
		$a2 = (new NotificationPreferenceKeys())->configKey('openregister_configuration', 'configuration-changed');
		$b = (new NotificationPreferenceKeys())->configKey('openregister_configuration', 'configuration-removed');

		$this->assertSame($a1, $a2, 'Same pair must map to the same compressed key.');
		$this->assertNotSame($a1, $b, 'Distinct pairs must map to distinct compressed keys.');
		$this->assertLessThanOrEqual(64, strlen($a1));
		$this->assertLessThanOrEqual(64, strlen($b));
	}

	public function testFallThroughToSchemaDefaultWhenNoOverride(): void {
		// No stored value → resolve to the schema default, tagged schema-default.
		$this->config->method('getUserValue')->willReturn('');

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['nc-notification']],
				userId: 'piet',
				topic: new PreferenceTopic(schemaSlug: 'meldingen', notificationKey: 'object_created')
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('schema-default', $effective['source']);
	}

	public function testOverrideFlipsSchemaDefaultOff(): void {
		$this->config->method('getUserValue')->willReturn('{"enabled":false}');

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'jan',
				topic: new PreferenceTopic(schemaSlug: 'meldingen', notificationKey: 'object_created')
			)
		);

		$this->assertFalse($effective['enabled']);
		$this->assertSame('user-override', $effective['source']);
	}

	public function testPerUserIsolation(): void {
		// jan has an override; piet has none — the same pair resolves
		// independently per user.
		$this->config->method('getUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, mixed $default = '') {
				return $uid === 'jan' ? '{"enabled":false}' : $default;
			}
		);

		$jan = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'jan',
				topic: new PreferenceTopic(schemaSlug: 'meldingen', notificationKey: 'object_created')
			)
		);
		$piet = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'piet',
				topic: new PreferenceTopic(schemaSlug: 'meldingen', notificationKey: 'object_created')
			)
		);

		$this->assertFalse($jan['enabled']);
		$this->assertTrue($piet['enabled']);
	}

	public function testChannelNarrowingRestrictsToSubset(): void {
		// Override narrows the two declared channels down to in-app only.
		$this->config->method('getUserValue')->willReturn('{"enabled":true,"channels":["nc-notification"]}');

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['nc-notification', 'push']],
				userId: 'jan',
				topic: new PreferenceTopic(schemaSlug: 'meldingen', notificationKey: 'object_created')
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame(['nc-notification'], $effective['channels']);
	}

	public function testSetOverrideClearsWhenNull(): void {
		$this->config->expects($this->once())
			->method('deleteUserValue')
			->with('jan', 'openregister', 'notification_pref/meldingen/object_created');
		$this->config->expects($this->never())->method('setUserValue');

		$this->service->storeOverride(write: new PreferenceWrite(party: 'jan', address: new PreferenceAddress(schemaSlug: 'meldingen', notificationKey: 'object_created'), value: null));
	}

	public function testSetOverrideWritesJson(): void {
		$this->config->expects($this->once())
			->method('setUserValue')
			->with(
				'jan',
				'openregister',
				'notification_pref/meldingen/object_created',
				$this->callback(static function (string $json): bool {
					$decoded = json_decode($json, true);
					return is_array($decoded) && ($decoded['enabled'] ?? null) === false;
				})
			);

		$this->service->storeOverride(write: new PreferenceWrite(party: 'jan', address: new PreferenceAddress(schemaSlug: 'meldingen', notificationKey: 'object_created'), value: ['enabled' => false]));
	}

	/**
	 * A schema with one notification, held by an organisation.
	 *
	 * @param int         $id           The schema id.
	 * @param string      $slug         The slug.
	 * @param string|null $organisation The holding organisation's UUID.
	 * @param string      $key          The notification key.
	 *
	 * @return Schema
	 */
	private function heldSchema(int $id, string $slug, ?string $organisation, string $key): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setTitle(ucfirst($slug));
		$schema->setApplication('pipelinq');
		$schema->setOrganisation($organisation);
		$schema->setConfiguration(['x-openregister-notifications' => [$key => ['enabled' => true]]]);
		return $schema;
	}//end heldSchema()

	/**
	 * The service over a schema mapper answering the active organisation's rows
	 * (multitenancy on) and every row (off), for a reader in these organisations.
	 *
	 * @param array<int, Schema> $active  Rows the active organisation reads.
	 * @param array<int, Schema> $all     Every row.
	 * @param array<int, string> $members The reader's organisations.
	 *
	 * @return NotificationPreferenceService
	 */
	private function serviceForMember(array $active, array $all, array $members): NotificationPreferenceService {
		$this->schemaMapper->method('findAll')->willReturnCallback(
			static fn (...$args): array => (($args[7] ?? true) === false) ? $all : $active
		);
		$this->config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, mixed $default = '') => $default
		);
		$organisations = $this->createMock(ActiveOrganisationReaderInterface::class);
		$organisations->method('memberOrganisationUuids')->willReturn($members);

		return new NotificationPreferenceService(
			config: $this->config,
			schemas: new ReadableNotificationSchemas(schemaMapper: $this->schemaMapper, organisations: $organisations),
			logger: $this->logger,
		);
	}//end serviceForMember()

	/**
	 * A reader acting in one organisation also lists the schemas another of
	 * THEIR organisations holds (the KCC agent against pipelinq's schemas),
	 * but never those of an organisation they are not in.
	 *
	 * @return void
	 */
	public function testGetEffectiveForUserListsMemberOrganisationsOnly(): void {
		$lead = $this->heldSchema(id: 1, slug: 'lead', organisation: 'org-default', key: 'newLead');
		$foreign = $this->heldSchema(id: 2, slug: 'secret', organisation: 'org-other', key: 'secretThing');
		$service = $this->serviceForMember(active: [], all: [$lead, $foreign], members: ['org-zuiddrecht', 'org-default']);

		$entries = $service->getEffectiveForUser('daan');

		$this->assertSame(['newLead'], array_column($entries, 'notification'));
	}//end testGetEffectiveForUserListsMemberOrganisationsOnly()

	/**
	 * A reader who belongs to no organisation gets only the active organisation's
	 * schemas: the unscoped read is not consulted, so even an unowned row stays out.
	 *
	 * @return void
	 */
	public function testGetEffectiveForUserWithoutMembershipsListsTheActiveRowsOnly(): void {
		$own = $this->heldSchema(id: 1, slug: 'lead', organisation: 'org-default', key: 'newLead');
		$unowned = $this->heldSchema(id: 2, slug: 'shared', organisation: null, key: 'sharedThing');
		$service = $this->serviceForMember(active: [$own], all: [$own, $unowned], members: []);

		$entries = $service->getEffectiveForUser('daan');

		$this->assertSame(['newLead'], array_column($entries, 'notification'));
	}//end testGetEffectiveForUserWithoutMembershipsListsTheActiveRowsOnly()

	/**
	 * Without a membership reader the list stays the active organisation's.
	 *
	 * @return void
	 */
	public function testGetEffectiveForUserWithoutMembershipsListsTheActiveOrganisation(): void {
		$this->schemaMapper->expects($this->once())->method('findAll')->willReturn([]);

		$this->assertSame([], $this->service->getEffectiveForUser('daan'));
	}//end testGetEffectiveForUserWithoutMembershipsListsTheActiveOrganisation()

	/**
	 * Two copies of one app's schema: the one the active organisation reads
	 * wins over a newer copy another of the reader's organisations holds.
	 *
	 * @return void
	 */
	public function testGetEffectiveForUserPrefersTheActiveOrganisationsCopy(): void {
		$own = $this->heldSchema(id: 1, slug: 'lead', organisation: 'org-zuiddrecht', key: 'ownLead');
		$own->setVersion('1.0.0');
		$other = $this->heldSchema(id: 2, slug: 'lead', organisation: 'org-default', key: 'otherLead');
		$other->setVersion('2.0.0');
		$service = $this->serviceForMember(active: [$own], all: [$own, $other], members: ['org-zuiddrecht', 'org-default']);

		$entries = $service->getEffectiveForUser('daan');

		$this->assertSame(['ownLead'], array_column($entries, 'notification'));
	}//end testGetEffectiveForUserPrefersTheActiveOrganisationsCopy()

	public function testGetEffectiveForUserMergesDeclaredNotifications(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('meldingen');
		$schema->setTitle('Meldingen');
		$schema->setApplication('pipelinq');
		$schema->setConfiguration([
			'x-openregister-notifications' => [
				'object_created' => ['enabled' => true, 'channels' => ['nc-notification']],
				'object_updated' => ['enabled' => false],
			],
		]);

		$this->schemaMapper->method('findAll')->willReturn([$schema]);
		// jan overrode object_created off; object_updated falls through.
		$this->config->method('getUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, mixed $default = '') {
				return $key === 'notification_pref/meldingen/object_created' ? '{"enabled":false}' : $default;
			}
		);

		$entries = $this->service->getEffectiveForUser('jan');

		$this->assertCount(2, $entries);
		$byKey = [];
		foreach ($entries as $e) {
			$byKey[$e['notification']] = $e;
		}

		$this->assertFalse($byKey['object_created']['enabled']);
		$this->assertSame('user-override', $byKey['object_created']['source']);
		$this->assertFalse($byKey['object_updated']['enabled']);
		$this->assertSame('schema-default', $byKey['object_updated']['source']);
		$this->assertSame('pipelinq', $byKey['object_created']['application']);
		$this->assertSame('pipelinq', $byKey['object_updated']['application']);
	}

	/**
	 * Two schema rows with one slug, an older version left behind by an
	 * import, list each rule once, read from the highest version: a
	 * preference is keyed by the slug, so a second row could only repeat it
	 * (DqPersoonlijkeInstellingen listed "Mijn dagelijkse werkoverzicht" twice).
	 */
	public function testOneSlugListsEachRuleOnceFromItsHighestVersion(): void {
		$old = new Schema();
		$old->setId(1515);
		$old->setSlug('workDigest');
		$old->setTitle('Work digest');
		$old->setVersion('1.0.0');
		$old->setApplication('dossiq');
		$old->setConfiguration(['x-openregister-notifications' => ['workDigestReady' => ['enabled' => false]]]);

		$new = new Schema();
		$new->setId(1532);
		$new->setSlug('workDigest');
		$new->setTitle('Work digest');
		$new->setVersion('1.0.1');
		$new->setApplication('dossiq');
		$new->setConfiguration(['x-openregister-notifications' => ['workDigestReady' => ['enabled' => true]]]);

		$other = new Schema();
		$other->setId(7);
		$other->setSlug('workDigest');
		$other->setTitle('Work digest');
		$other->setVersion('9.0.0');
		$other->setApplication('pipelinq');
		$other->setConfiguration(['x-openregister-notifications' => ['workDigestReady' => ['enabled' => false]]]);

		$this->schemaMapper->method('findAll')->willReturn([$old, $new, $other]);
		$this->config->method('getUserValue')->willReturnArgument(3);

		$entries = $this->service->getEffectiveForUser('jan');

		$dossiq = array_values(array_filter($entries, static fn (array $e): bool => $e['application'] === 'dossiq'));
		$this->assertCount(1, $dossiq);
		$this->assertTrue($dossiq[0]['enabled']);
		$this->assertCount(2, $entries, 'another app\'s schema with the same slug is its own row');
	}
}
