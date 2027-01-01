<?php

/**
 * Tests for the break-glass take steps: who is told, what the notice says and which reason is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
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
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The take steps BreakGlassService shares in from BreakGlassTakeSteps.
 */
#[CoversTrait(\OCA\OpenRegister\Service\Rbac\BreakGlassTakeSteps::class)]
final class BreakGlassTakeStepsTest extends TestCase {

	/**
	 * 2 March 2026, 09:00 UTC.
	 */
	private const NOW = 1772442000;

	/**
	 * The uids told, in order.
	 *
	 * @var string[]
	 */
	private array $told = [];

	/**
	 * The subject parameters of every notice sent.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $subjects = [];

	/**
	 * Reset the recorders.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->told     = [];
		$this->subjects = [];
	}//end setUp()

	/**
	 * A service for the signed-in user ana, with the given groups and their members.
	 *
	 * @param array<string, string[]> $groups The existing groups, each with its members' uids.
	 *
	 * @return BreakGlassService The service.
	 */
	private function service(array $groups = []): BreakGlassService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ana');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$manager = $this->createMock(IGroupManager::class);
		$manager->method('getUserGroupIds')->willReturn([]);
		$manager->method('get')->willReturnCallback(
			function (string $groupId) use ($groups): ?IGroup {
				if (isset($groups[$groupId]) === false) {
					return null;
				}

				$members = [];
				foreach ($groups[$groupId] as $uid) {
					$member = $this->createMock(IUser::class);
					$member->method('getUID')->willReturn($uid);
					$members[] = $member;
				}

				$group = $this->createMock(IGroup::class);
				$group->method('getUsers')->willReturn($members);
				return $group;
			}
		);

		$trail = $this->createMock(AuditTrailMapper::class);
		$trail->method('findObjectActions')->willReturn([]);
		$trail->method('createAuditTrailEntry')->willReturn(new AuditTrail());

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getTime')->willReturn(self::NOW);

		return new BreakGlassService(
			trail: $trail,
			people: new BreakGlassPeople(userSession: $session, groupManager: $manager, notifications: $this->notifier()),
			runtime: new BreakGlassRuntime(appConfig: $config, clock: $clock, logger: new NullLogger())
		);
	}//end service()

	/**
	 * A notifier that records who it told and the subject of each notice.
	 *
	 * @return INotificationManager The notifier.
	 */
	private function notifier(): INotificationManager {
		$manager = $this->createMock(INotificationManager::class);
		$manager->method('createNotification')->willReturnCallback(
			function (): INotification {
				$notification = $this->createMock(INotification::class);
				foreach (['setApp', 'setDateTime', 'setObject'] as $setter) {
					$notification->method($setter)->willReturnSelf();
				}

				$notification->method('setUser')->willReturnCallback(
					function (string $uid) use ($notification): INotification {
						$this->told[] = $uid;
						return $notification;
					}
				);
				$notification->method('setSubject')->willReturnCallback(
					function (string $subject, array $parameters = []) use ($notification): INotification {
						$this->subjects[] = $parameters;
						return $notification;
					}
				);

				return $notification;
			}
		);

		return $manager;
	}//end notifier()

	/**
	 * A schema declaring the given verbs for four hours, telling the given users and groups.
	 *
	 * @param string[] $users  The users told.
	 * @param string[] $groups The groups told.
	 * @param string[] $verbs  The verbs the take grants.
	 *
	 * @return Schema The schema.
	 */
	private static function declaring(array $users, array $groups = [], array $verbs = ['read']): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			[
				BreakGlassDeclaration::ANNOTATION => [
					'verbs' => $verbs,
					'maxDuration' => 'PT4H',
					'notify' => ['users' => $users, 'groups' => $groups],
				],
			]
		);

		return $schema;
	}//end declaring()

	/**
	 * A record, with or without a name.
	 *
	 * @param string|null $name The record's name.
	 *
	 * @return ObjectEntity The record.
	 */
	private static function record(?string $name = 'Aanvraag 13'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('b1a55000-0000-4000-8000-000000000003');
		if ($name !== null) {
			$object->setName($name);
		}

		return $object;
	}//end record()

	/**
	 * A person declared by name and in two declared groups is told once, the others in declared order.
	 *
	 * @return void
	 */
	public function testEveryRecipientIsToldOnceInDeclaredOrder(): void {
		$service = $this->service(groups: ['team' => ['bob', 'teamlead'], 'beheer' => ['teamlead', 'carla']]);

		$service->take(object: self::record(), schema: self::declaring(users: ['teamlead'], groups: ['team', 'beheer']), reason: 'balie');

		$this->assertSame(['teamlead', 'bob', 'carla'], $this->told);
	}//end testEveryRecipientIsToldOnceInDeclaredOrder()

	/**
	 * The notice names the record, its uuid, the taker, the verbs joined by commas, the end and the reason.
	 *
	 * @return void
	 */
	public function testTheNoticeCarriesTheRecordAndTheTake(): void {
		$this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead'], verbs: ['read', 'update']), reason: 'balie');

		$this->assertCount(1, $this->subjects);
		$subject = $this->subjects[0];
		$this->assertSame('Aanvraag 13', $subject['objectTitle']);
		$this->assertSame('b1a55000-0000-4000-8000-000000000003', $subject['objectUuid']);
		$this->assertSame('ana', $subject['grantee']);
		$this->assertSame('read, update', $subject['verbs']);
		$this->assertSame('2026-03-02T13:00:00+00:00', $subject['until']);
		$this->assertSame('balie', $subject['reason']);
	}//end testTheNoticeCarriesTheRecordAndTheTake()

	/**
	 * A record without a name is named in the notice by its uuid.
	 *
	 * @return void
	 */
	public function testARecordWithoutANameIsNamedByItsUuid(): void {
		$this->service()->take(object: self::record(name: null), schema: self::declaring(users: ['teamlead']), reason: 'balie');

		$this->assertSame('b1a55000-0000-4000-8000-000000000003', $this->subjects[0]['objectTitle']);
	}//end testARecordWithoutANameIsNamedByItsUuid()

	/**
	 * A reason of only spaces is no reason: the take is refused and nobody is told.
	 *
	 * @return void
	 */
	public function testAReasonOfOnlySpacesIsRefused(): void {
		try {
			$this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead']), reason: "  \t ");
			$this->fail('A blank reason was accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('A reason is required to take emergency access', $e->getMessage());
		}

		$this->assertSame([], $this->told);
	}//end testAReasonOfOnlySpacesIsRefused()

	/**
	 * A reason that is not text is refused the same way.
	 *
	 * @return void
	 */
	public function testAReasonThatIsNotTextIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service()->take(object: self::record(), schema: self::declaring(users: ['teamlead']), reason: ['balie']);
	}//end testAReasonThatIsNotTextIsRefused()
}//end class
