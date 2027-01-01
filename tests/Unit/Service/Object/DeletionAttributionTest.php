<?php

/**
 * DeletionAttribution: who deleted an object, under which organisation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;
use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionTarget;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The deleted metadata and the acting user, with and without a session user, organisation or window service.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\DeletionAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class DeletionAttributionTest extends TestCase {

	/**
	 * The warnings logged.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * An attribution for that session user, whose organisation lookup answers or throws.
	 *
	 * @param string|null                $uid     The session user id, or null without a session user.
	 * @param string|\Throwable|null     $org     The active organisation, or what the lookup throws.
	 * @param DeletionWindowService|null $windows The window service, when wired.
	 *
	 * @return DeletionAttribution
	 */
	private function attribution(?string $uid, string|\Throwable|null $org, ?DeletionWindowService $windows = null): DeletionAttribution {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$organisations = $this->createMock(OrganisationMapperInterface::class);
		if ($org instanceof \Throwable) {
			$organisations->method('getActiveOrganisationWithFallback')->willThrowException($org);
		} else {
			$organisations->method('getActiveOrganisationWithFallback')->with($uid)->willReturn($org);
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new DeletionAttribution(userSession: $session, organisationMapper: $organisations, logger: $logger, windowService: $windows);
	}//end attribution()

	/**
	 * A target object with a uuid.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return DeletionTarget
	 */
	private static function target(?Schema $schema = null): DeletionTarget {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return new DeletionTarget(object: $object, register: null, schema: $schema);
	}//end target()

	/**
	 * The metadata names the session user, the object and the organisation, stamped now in ATOM form.
	 *
	 * @return void
	 */
	public function testTheMetadataNamesUserObjectAndOrganisation(): void {
		$before = new DateTimeImmutable('-1 second');
		$data   = $this->attribution(uid: 'alice', org: 'org-1')->deletedMetadata(target: self::target());
		$after  = new DateTimeImmutable('+1 second');

		$this->assertSame(['deletedBy', 'deletedAt', 'objectId', 'organisation'], array_keys($data));
		$this->assertSame(['alice', 'obj-1', 'org-1'], [$data['deletedBy'], $data['objectId'], $data['organisation']]);
		$stamped = DateTimeImmutable::createFromFormat(DateTime::ATOM, $data['deletedAt']);
		$this->assertNotFalse($stamped);
		$this->assertTrue($stamped >= $before && $stamped <= $after);
	}//end testTheMetadataNamesUserObjectAndOrganisation()

	/**
	 * Without a session user the deleter is system and no organisation is looked up.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheDeleterIsSystem(): void {
		$data = $this->attribution(uid: null, org: new RuntimeException('must not be asked'))->deletedMetadata(target: self::target());

		$this->assertSame(['system', null], [$data['deletedBy'], $data['organisation']]);
		$this->assertSame([], $this->warnings);
	}//end testWithoutAUserTheDeleterIsSystem()

	/**
	 * A failing organisation lookup, even an Error, is logged and leaves the organisation empty.
	 *
	 * @return void
	 */
	public function testAFailingOrganisationLookupIsLogged(): void {
		$data = $this->attribution(uid: 'alice', org: new \Error('no database'))->deletedMetadata(target: self::target());

		$this->assertSame(['alice', null], [$data['deletedBy'], $data['organisation']]);
		$this->assertSame(['[DeleteObject] Failed to get active organisation during delete'], $this->warnings);
	}//end testAFailingOrganisationLookupIsLogged()

	/**
	 * A wired window service adds the recovery window for the target's schema at the same moment.
	 *
	 * @return void
	 */
	public function testAWindowServiceAddsTheRecoveryWindow(): void {
		$schema  = new Schema();
		$windows = $this->createMock(DeletionWindowService::class);
		$seen    = [];
		$windows->expects($this->once())->method('openWindow')->willReturnCallback(
			function (?Schema $schema, ?DateTimeImmutable $deletedAt) use (&$seen): array {
				$seen = [$schema, $deletedAt];
				return ['destroyableFrom' => 'later', 'retentionDays' => 30];
			}
		);

		$data = $this->attribution(uid: 'alice', org: 'org-1', windows: $windows)->deletedMetadata(target: self::target(schema: $schema));

		$this->assertSame($schema, $seen[0]);
		$this->assertSame($data['deletedAt'], $seen[1]->format(DateTime::ATOM));
		$this->assertSame(['later', 30, 'org-1'], [$data['destroyableFrom'], $data['retentionDays'], $data['organisation']]);
	}//end testAWindowServiceAddsTheRecoveryWindow()

	/**
	 * The acting user is the session user with the organisation, or system with none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-api-consumer-context-via-jwt
	 */
	public function testTheActingUser(): void {
		$this->assertSame(['alice', 'org-1'], $this->attribution(uid: 'alice', org: 'org-1')->actingUser());
		$this->assertSame(['system', null], $this->attribution(uid: null, org: null)->actingUser());
		$this->assertSame(['alice', null], $this->attribution(uid: 'alice', org: new RuntimeException('down'))->actingUser());
	}//end testTheActingUser()

	/**
	 * Without a window service there is no recovery window end.
	 *
	 * @return void
	 */
	public function testWithoutAWindowServiceThereIsNoRecoveryWindowEnd(): void {
		$this->assertNull($this->attribution(uid: 'alice', org: null)->recoveryWindowEnd(schema: new Schema()));
	}//end testWithoutAWindowServiceThereIsNoRecoveryWindowEnd()

	/**
	 * The recovery window ends where the schema's window says the object is destroyable.
	 *
	 * @return void
	 */
	public function testTheRecoveryWindowEndsWhereTheSchemasWindowSaysItIsDestroyable(): void {
		$schema  = new Schema();
		$windows = $this->createMock(DeletionWindowService::class);
		$windows->expects($this->once())->method('openWindow')
			->with($schema, $this->isInstanceOf(DateTimeImmutable::class))
			->willReturn(['destroyableFrom' => '2027-01-31T10:00:00+01:00']);

		$end = $this->attribution(uid: 'alice', org: null, windows: $windows)->recoveryWindowEnd(schema: $schema);

		$this->assertSame('2027-01-31T10:00:00+01:00', $end?->format(DATE_ATOM));
	}//end testTheRecoveryWindowEndsWhereTheSchemasWindowSaysItIsDestroyable()

	/**
	 * A window without a readable end has no recovery window end.
	 *
	 * @return void
	 */
	public function testAWindowWithoutAReadableEndHasNoRecoveryWindowEnd(): void {
		foreach ([[], ['destroyableFrom' => 'next week'], ['destroyableFrom' => null]] as $window) {
			$windows = $this->createMock(DeletionWindowService::class);
			$windows->method('openWindow')->willReturn($window);

			$this->assertNull($this->attribution(uid: 'alice', org: null, windows: $windows)->recoveryWindowEnd(schema: null));
		}
	}//end testAWindowWithoutAReadableEndHasNoRecoveryWindowEnd()
}//end class
