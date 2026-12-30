<?php

/**
 * Tests for the paths where emergency access answers no, or carries on past a failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration;
use OCA\OpenRegister\Service\Rbac\BreakGlassPeople;
use OCA\OpenRegister\Service\Rbac\BreakGlassRuntime;
use OCA\OpenRegister\Service\Rbac\BreakGlassService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * A missing recipient group, a notifier that fails, an unreadable limit, a record without uuid and a forged trail row.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\BreakGlassService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassTake::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassRuntime::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassAsk::class)]
final class BreakGlassServiceFailSoftTest extends TestCase {

	/**
	 * The clock fixture: 2026-03-02T09:00:00Z.
	 *
	 * @var integer
	 */
	private const NOW = 1772442000;

	/**
	 * The warnings logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $warnings = [];

	/**
	 * The users told.
	 *
	 * @var string[]
	 */
	private array $told = [];

	/**
	 * The trail rows written, as action names.
	 *
	 * @var string[]
	 */
	private array $written = [];

	/**
	 * Reset the fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->warnings = [];
		$this->told = [];
		$this->written = [];
	}//end setUp()

	/**
	 * The service for `ana`, over the given trail rows, config and notifier.
	 *
	 * @param array<int, mixed> $rows        What the trail answers for the takes.
	 * @param bool              $configFails Whether reading the limit throws.
	 * @param string[]          $failFor     Recipients whose notification throws.
	 *
	 * @return BreakGlassService The service.
	 */
	private function service(array $rows = [], bool $configFails = false, array $failFor = []): BreakGlassService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ana');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$groups->method('get')->willReturn(null);

		$trail = $this->createMock(AuditTrailMapper::class);
		$trail->method('findObjectActions')->willReturn($rows);
		$trail->method('createAuditTrailEntry')->willReturnCallback(
			function (ObjectEntity $object, string $action): AuditTrail {
				$this->written[] = $action;
				return new AuditTrail();
			}
		);

		$config = $this->createMock(IAppConfig::class);
		if ($configFails === true) {
			$config->method('getValueString')->willThrowException(new RuntimeException('config table locked'));
		} else {
			$config->method('getValueString')->willReturn('');
		}

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getTime')->willReturn(self::NOW);

		return new BreakGlassService(
			trail: $trail,
			people: new BreakGlassPeople(userSession: $session, groupManager: $groups, notifications: $this->notifier(failFor: $failFor)),
			runtime: new BreakGlassRuntime(appConfig: $config, clock: $clock, logger: $this->logger())
		);
	}//end service()

	/**
	 * A notifier that records who it told and throws for the named users.
	 *
	 * @param string[] $failFor The users whose notice throws.
	 *
	 * @return INotificationManager The notifier.
	 */
	private function notifier(array $failFor): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function () use ($failFor): INotification {
				$notification = $this->createMock(INotification::class);
				foreach (['setApp', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}

				$notification->method('setUser')->willReturnCallback(
					function (string $uid) use ($failFor, $notification): INotification {
						if (in_array($uid, $failFor, true) === true) {
							throw new RuntimeException('notifier down for ' . $uid);
						}

						$this->told[] = $uid;
						return $notification;
					}
				);

				return $notification;
			}
		);

		return $manager;
	}//end notifier()

	/**
	 * A logger keeping its warnings.
	 *
	 * @return AbstractLogger The logger.
	 */
	private function logger(): AbstractLogger {
		$warnings = &$this->warnings;
		return new class($warnings) extends AbstractLogger {
			/**
			 * Constructor.
			 *
			 * @param array $warnings Where the warnings go.
			 */
			public function __construct(private array &$warnings) {
			}

			/**
			 * Keep a warning.
			 *
			 * @param mixed              $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				if ($level === 'warning') {
					$this->warnings[] = [(string)$message, $context];
				}
			}
		};
	}//end logger()

	/**
	 * A schema declaring read for four hours with the given recipients.
	 *
	 * @param string[] $users  The users told.
	 * @param string[] $groups The groups told.
	 *
	 * @return Schema The schema.
	 */
	private static function declaring(array $users, array $groups = []): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			[
				BreakGlassDeclaration::ANNOTATION => [
					'verbs' => ['read'],
					'maxDuration' => 'PT4H',
					'notify' => ['users' => $users, 'groups' => $groups],
				],
			]
		);

		return $schema;
	}//end declaring()

	/**
	 * A record, optionally without uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity The record.
	 */
	private static function record(string $uuid = 'b1a55000-0000-4000-8000-000000000002'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName('Aanvraag 13');

		return $object;
	}//end record()

	/**
	 * A declared group that no longer exists is skipped with a warning; the declared user is still told.
	 *
	 * @return void
	 */
	public function testAMissingRecipientGroupIsSkippedAndTheOthersAreTold(): void {
		$grant = $this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead'], groups: ['opgeheven-team']), reason: 'balie');

		$this->assertSame('ana', $grant['grantee']);
		$this->assertSame(['teamlead'], $this->told);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('recipient group does not exist', $this->warnings[0][0]);
		$this->assertSame('opgeheven-team', $this->warnings[0][1]['group']);
		$this->assertSame('ana', $this->warnings[0][1]['grantee']);
	}//end testAMissingRecipientGroupIsSkippedAndTheOthersAreTold()

	/**
	 * A recipient who cannot be told is logged; the take stands and the next recipient is still told.
	 *
	 * @return void
	 */
	public function testARecipientWhoCannotBeToldDoesNotUndoTheTake(): void {
		$grant = $this->service(failFor: ['teamlead'])->take(object: self::record(), schema: self::declaring(users: ['teamlead', 'beheerder']), reason: 'balie');

		$this->assertSame('balie', $grant['reason']);
		$this->assertSame([BreakGlassService::TAKEN_ACTION], $this->written);
		$this->assertSame(['beheerder'], $this->told);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('Could not tell a recipient', $this->warnings[0][0]);
		$this->assertSame('notifier down for teamlead', $this->warnings[0][1]['error']);
		$this->assertSame('b1a55000-0000-4000-8000-000000000002', $this->warnings[0][1]['uuid']);
	}//end testARecipientWhoCannotBeToldDoesNotUndoTheTake()

	/**
	 * A limit that cannot be read counts as none administered: the take runs to the declared maximum.
	 *
	 * @return void
	 */
	public function testAnUnreadableLimitLeavesTheDeclaredMaximum(): void {
		$grant = $this->service(configFails: true)->take(object: self::record(), schema: self::declaring(users: ['teamlead']), reason: 'balie');

		$this->assertSame('2026-03-02T09:00:00+00:00', $grant['takenAt']);
		$this->assertSame('2026-03-02T13:00:00+00:00', $grant['until']);
	}//end testAnUnreadableLimitLeavesTheDeclaredMaximum()

	/**
	 * A record without uuid admits nobody, even with a take on the trail.
	 *
	 * @return void
	 */
	public function testARecordWithoutUuidAdmitsNobody(): void {
		$taken = $this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead']), reason: 'balie');
		$row = self::row(context: $taken, actor: 'ana');

		$service = $this->service(rows: [$row]);
		$this->assertTrue($service->grants(userId: 'ana', object: self::record(), schema: self::declaring(users: ['teamlead']), verb: 'read'));
		$this->assertFalse($service->grants(userId: 'ana', object: self::record(uuid: ''), schema: self::declaring(users: ['teamlead']), verb: 'read'));
	}//end testARecordWithoutUuidAdmitsNobody()

	/**
	 * A trail row whose actor is not its grantee, or whose context is no take, yields no take.
	 *
	 * @return void
	 */
	public function testARowNamingSomebodyElseOrNoTakeYieldsNothing(): void {
		$taken = $this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead']), reason: 'balie');

		$forged = self::row(context: $taken, actor: 'mallory');
		$empty = self::row(context: ['note' => 'geen take'], actor: 'ana');
		$genuine = self::row(context: $taken, actor: 'ana');

		$service = $this->service(rows: [$forged, $empty, 'not a row', $genuine]);
		$takes = $service->takesOn(objectUuid: 'b1a55000-0000-4000-8000-000000000002');

		$this->assertCount(1, $takes);
		$this->assertSame('ana', $takes[0]->grantee);

		$this->assertSame([], $this->service(rows: [$forged, $empty])->takesOn(objectUuid: 'b1a55000-0000-4000-8000-000000000002'));
		$this->assertFalse($this->service(rows: [$forged])->grants(userId: 'ana', object: self::record(), schema: self::declaring(users: ['teamlead']), verb: 'read'));
	}//end testARowNamingSomebodyElseOrNoTakeYieldsNothing()

	/**
	 * One take row on the trail.
	 *
	 * @param array  $context The take's context.
	 * @param string $actor   The row's actor.
	 *
	 * @return AuditTrail The row.
	 */
	private static function row(array $context, string $actor): AuditTrail {
		$row = new AuditTrail();
		$row->setAction(BreakGlassService::TAKEN_ACTION);
		$row->setChanged($context);
		$row->setUser($actor);

		return $row;
	}//end row()
}//end class
