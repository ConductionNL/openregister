<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\PreferenceWrite;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceKeys;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceService;
use OCA\OpenRegister\Notifications\Service\Notification\ReadableNotificationSchemas;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;
use OCA\OpenRegister\Notifications\Service\Notification\UserGroupServices;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;

/**
 * Covers the three-layer merge and the scoped preference.
 *
 * The thing under test is not "does a value come back" — the two-layer version
 * already did that — but WHICH layer decided and whether the read says so. A
 * merged preference that cannot name its source is a support call with three
 * possible answers and none of them offered.
 */
class NotificationPreferenceLayersTest extends TestCase {
	private IConfig&MockObject $config;
	private SchemaMapper&MockObject $schemaMapper;
	private LoggerInterface&MockObject $logger;
	private IGroupManager&MockObject $groupManager;
	private IUserManager&MockObject $userManager;
	private NotificationPreferenceService $service;

	/**
	 * Stored per-user values, keyed by config key.
	 *
	 * @var array<string, string>
	 */
	private array $userValues = [];

	/**
	 * Stored app values (the group defaults and template edits), keyed by config key.
	 *
	 * @var array<string, string>
	 */
	private array $appValues = [];

	protected function setUp(): void {
		parent::setUp();
		$this->config = $this->createMock(IConfig::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);

		$this->config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default = ''): string
				=> ($this->userValues[$uid . '|' . $key] ?? $default)
		);
		$this->config->method('setUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value): void {
				$this->userValues[$uid . '|' . $key] = $value;
			}
		);
		$this->config->method('deleteUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key): void {
				unset($this->userValues[$uid . '|' . $key]);
			}
		);
		$this->config->method('getAppValue')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->appValues[$key] ?? $default)
		);
		$this->config->method('setAppValue')->willReturnCallback(
			function (string $app, string $key, string $value): void {
				$this->appValues[$key] = $value;
			}
		);
		$this->config->method('deleteAppValue')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->appValues[$key]);
			}
		);

		$user = $this->createMock(IUser::class);
		$this->userManager->method('get')->willReturn($user);

		$this->service = new NotificationPreferenceService(
			$this->config,
			new ReadableNotificationSchemas($this->schemaMapper),
			$this->logger,
			new UserGroupServices($this->groupManager, $this->userManager)
		);
	}

	/**
	 * Put the user in these groups for the rest of the test.
	 *
	 * @param array<int, string> $groupIds The groups.
	 */
	private function inGroups(array $groupIds): void {
		$this->groupManager->method('getUserGroupIds')->willReturn($groupIds);
	}

	/**
	 * The schema default decides when nothing else is stored, and says so.
	 */
	public function testSchemaDefaultDecidesAndIsNamed(): void {
		$this->inGroups(['behandelaars']);

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email', 'nc-notification']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('schema-default', $effective['source']);
		$this->assertSame('global', $effective['scope']);
		$this->assertSame(['email', 'nc-notification'], $effective['channels']);
	}

	/**
	 * A team default overrides the schema default, and the layer is named as the group.
	 */
	public function testGroupDefaultOverridesSchemaDefaultAndIsNamed(): void {
		$this->inGroups(['behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true, 'channels' => ['nc-notification']]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email', 'nc-notification']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertSame(['nc-notification'], $effective['channels']);
		$this->assertSame('group-default', $effective['source']);
	}

	/**
	 * The user still wins over their team's default, and the layer says so.
	 */
	public function testUserOverrideBeatsGroupDefault(): void {
		$this->inGroups(['behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true, 'channels' => ['nc-notification']]));
		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true, 'channels' => ['email']]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email', 'nc-notification']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertSame(['email'], $effective['channels']);
		$this->assertSame('user-override', $effective['source']);
	}

	/**
	 * A group default belongs to the group: a user in a different group sees
	 * the schema default, not somebody else's team setting.
	 */
	public function testAGroupDefaultDoesNotReachAnotherGroup(): void {
		$this->inGroups(['baliemedewerkers']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email']],
				userId: 'bram',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('schema-default', $effective['source']);
	}

	/**
	 * Loud for one schema, quiet everywhere else: a scoped value overrides the
	 * same user's global one, for that scope only.
	 */
	public function testAScopedValueBeatsTheSamePartysGlobalValue(): void {
		$this->inGroups([]);

		// Globally off.
		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));
		// On for vergunningen.
		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'schema:vergunning'), value: ['enabled' => true, 'channels' => ['email']]));

		$scoped = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:vergunning'])
			)
		);
		$elsewhere = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:melding'])
			)
		);

		$this->assertTrue($scoped['enabled'], 'the scoped value should apply on its own schema');
		$this->assertSame('schema:vergunning', $scoped['scope']);
		$this->assertFalse($elsewhere['enabled'], 'another schema falls through to the global value');
		$this->assertSame('global', $elsewhere['scope']);
	}

	/**
	 * An unset scope falls through to the global value with nothing stored for
	 * it: no row needs to pre-exist, which is what keeps this migration-free.
	 */
	public function testAnUnsetScopeFallsThroughToTheGlobalValue(): void {
		$this->inGroups([]);

		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:zaak', 'register:7'])
			)
		);

		$this->assertFalse($effective['enabled']);
		$this->assertSame('global', $effective['scope']);
		$this->assertSame('user-override', $effective['source']);
	}

	/**
	 * The narrowest scope wins among several that are set, in the order the
	 * service declares: schema, then domain, then register.
	 */
	public function testTheNarrowestScopeWins(): void {
		$this->inGroups([]);

		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'register:7'), value: ['enabled' => false]));
		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'schema:zaak'), value: ['enabled' => true]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => false],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:zaak', 'register:7'])
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('schema:zaak', $effective['scope']);
	}

	/**
	 * Across groups the narrowest scope wins, not the first group that holds
	 * any value (#3975 finding 4): a later group's schema-scoped default beats
	 * an earlier group's global one.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-preference-may-be-scoped-to-a-register-a-schema-or-a-declared-domain-req-nrg-003
	 */
	public function testTheNarrowestGroupScopeWinsAcrossGroups(): void {
		$this->inGroups(['baliemedewerkers', 'behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'baliemedewerkers', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));
		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'schema:vergunning'), value: ['enabled' => true, 'channels' => ['email']]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:vergunning'])
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('group-default', $effective['source']);
		$this->assertSame('schema:vergunning', $effective['scope']);
	}

	/**
	 * Among equally scoped groups the first in group-manager order decides.
	 */
	public function testAmongEquallyScopedGroupsTheFirstDecides(): void {
		$this->inGroups(['baliemedewerkers', 'behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'baliemedewerkers', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));
		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn', scopes: ['schema:vergunning'])
			)
		);

		$this->assertFalse($effective['enabled']);
		$this->assertSame('global', $effective['scope']);
	}

	/**
	 * The trace behind the answer: every layer that contributed, in order.
	 */
	public function testTheLayersAreTraced(): void {
		$this->inGroups(['behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true, 'channels' => ['nc-notification']]));
		$this->service->storeOverride(write: new PreferenceWrite(party: 'anna', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email', 'nc-notification']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$names = array_column($effective['layers'], 'layer');
		$this->assertSame(['schema-default', 'group-default', 'user-override'], $names);
		$this->assertFalse($effective['enabled']);
	}

	/**
	 * A group cannot hand its members a channel the rule does not declare.
	 */
	public function testAGroupCannotWidenBeyondTheSchemasChannels(): void {
		$this->inGroups(['behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => true, 'channels' => ['email', 'talk']]));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true, 'channels' => ['email']],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertSame(['email'], $effective['channels']);
	}

	/**
	 * Clearing a group default restores the layer below it.
	 */
	public function testClearingAGroupDefaultRestoresTheSchemaDefault(): void {
		$this->inGroups(['behandelaars']);

		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: ['enabled' => false]));
		$this->service->storeGroupDefault(write: new PreferenceWrite(party: 'behandelaars', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn'), value: null));

		$effective = $this->service->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: ['enabled' => true],
				userId: 'anna',
				topic: new PreferenceTopic(schemaSlug: 'zaak', notificationKey: 'termijn')
			)
		);

		$this->assertTrue($effective['enabled']);
		$this->assertSame('schema-default', $effective['source']);
	}

	/**
	 * A scoped key is distinct from the global one it sits beside, so setting
	 * one can never overwrite the other.
	 */
	public function testAScopedKeyIsDistinctFromTheGlobalKey(): void {
		$this->assertNotSame(
			(new NotificationPreferenceKeys())->configKey('zaak', 'termijn'),
			(new NotificationPreferenceKeys())->scopedKeyFor(new PreferenceAddress('zaak', 'termijn', 'schema:zaak'))
		);
		$this->assertLessThanOrEqual(64, strlen((new NotificationPreferenceKeys())->scopedKeyFor(new PreferenceAddress('zaak', 'termijn', 'schema:zaak'))));
	}

	/**
	 * A long scope + slug + key still compresses to a key the column accepts,
	 * and two different long triples do not collide on one row.
	 */
	public function testALongScopedKeyCompressesWithoutColliding(): void {
		$one = (new NotificationPreferenceKeys())->scopedKeyFor(
			new PreferenceAddress('openregister_configuration', 'configuration-changed', 'domain:vergunningen-en-handhaving-afdeling-west')
		);
		$two = (new NotificationPreferenceKeys())->scopedKeyFor(
			new PreferenceAddress('openregister_configuration', 'configuration-changed', 'domain:vergunningen-en-handhaving-afdeling-oost')
		);

		$this->assertLessThanOrEqual(64, strlen($one));
		$this->assertLessThanOrEqual(64, strlen($two));
		$this->assertNotSame($one, $two);
	}
}
