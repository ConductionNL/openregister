<?php

declare(strict_types=1);

/**
 * UserService export and avatar unit tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\User\UserAccountStores;
use OCA\OpenRegister\Service\User\UserPlatform;
use OCA\OpenRegister\Service\User\UserStorage;
use OCA\OpenRegister\Service\UserService;
use OCP\Accounts\IAccountManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAvatarManager;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The avatar capability refusal and the audit trail of the personal data export.
 *
 * @covers \OCA\OpenRegister\Service\UserService
 * @uses   \OCA\OpenRegister\Service\User\UserAccountStores
 * @uses   \OCA\OpenRegister\Service\User\UserPlatform
 * @uses   \OCA\OpenRegister\Service\User\UserStorage
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ActorTrailQuery
 * @uses   \OCA\OpenRegister\Db\AuditTrail\ActionWindow
 */
class UserServiceExportAndAvatarTest extends TestCase {

	/**
	 * Build a UserService with its profile builder stubbed out.
	 *
	 * @param IConfig          $config     The config double
	 * @param AuditTrailMapper $auditTrail The audit trail double
	 * @param IAvatarManager   $avatars    The avatar manager double
	 *
	 * @return UserService The service.
	 */
	private function service(IConfig $config, AuditTrailMapper $auditTrail, IAvatarManager $avatars): UserService {
		$service = $this->getMockBuilder(UserService::class)
			->setConstructorArgs(
				[
					new UserAccountStores(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class),
						accountManager: $this->createMock(IAccountManager::class),
						avatarManager: $avatars
					),
					new UserPlatform(
						userSession: $this->createMock(IUserSession::class),
						eventDispatcher: $this->createMock(IEventDispatcher::class),
						l10nFactory: $this->createMock(IFactory::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					new UserStorage(
						config: $config,
						db: $this->createMock(IDBConnection::class),
						auditTrailMapper: $auditTrail,
						secureRandom: $this->createMock(ISecureRandom::class),
						auditEntries: $this->createMock(AuditEntryWriterInterface::class)
					),
					$this->createMock(OrganisationService::class),
				]
			)
			->onlyMethods(['buildUserDataArray'])
			->getMock();
		$service->method('buildUserDataArray')->willReturn(['uid' => 'jan', 'organisations' => [['uuid' => 'o1']]]);
		return $service;
	}//end service()

	/**
	 * A backend that cannot change avatars refuses the delete with a 409 and touches no avatar.
	 *
	 * @return void
	 */
	public function testDeleteAvatarIsRefusedWhenTheBackendCannotChangeIt(): void {
		$user = $this->createMock(IUser::class);
		$user->method('canChangeAvatar')->willReturn(false);
		$avatars = $this->createMock(IAvatarManager::class);
		$avatars->expects($this->never())->method('getAvatar');

		$service = $this->service($this->createMock(IConfig::class), $this->createMock(AuditTrailMapper::class), $avatars);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(409);
		$this->expectExceptionMessage('Avatar changes are not supported by your authentication backend');
		$service->deleteAvatar($user);
	}//end testDeleteAvatarIsRefusedWhenTheBackendCannotChangeIt()

	/**
	 * The export serialises every audit trail entry and carries the profile's organisations.
	 *
	 * @return void
	 */
	public function testExportSerialisesEveryAuditTrailEntry(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('0');
		$config->expects($this->once())->method('setUserValue')
			->with('jan', 'openregister', 'last_export_time', $this->isType('string'));

		$entry = new class {
			/** @return array */
			public function jsonSerialize(): array {
				return ['action' => 'update'];
			}
		};
		$auditTrail = $this->createMock(AuditTrailMapper::class);
		$auditTrail->expects($this->once())->method('findActorTrail')->willReturn(['results' => [$entry, $entry]]);

		$export = $this->service($config, $auditTrail, $this->createMock(IAvatarManager::class))->exportPersonalData($user);

		$this->assertSame([['action' => 'update'], ['action' => 'update']], $export['auditTrail']);
		$this->assertSame([['uuid' => 'o1']], $export['organisations']);
		$this->assertSame([], $export['objects']);
	}//end testExportSerialisesEveryAuditTrailEntry()
}//end class
