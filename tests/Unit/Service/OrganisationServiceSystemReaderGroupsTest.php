<?php

/**
 * OrganisationService::getSystemReaderGroups characterisation tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices;
use OCA\OpenRegister\Service\Organisation\OrganisationUserServices;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\ISession;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how the configured system reader groups are parsed.
 */
class OrganisationServiceSystemReaderGroupsTest extends TestCase {
	/**
	 * Configured strings and the group list they give.
	 *
	 * @return array<string, array{string, string[]}>
	 */
	public static function configuredGroups(): array {
		return [
			'unset' => ['', []],
			'single' => ['readers', ['readers']],
			'trimmed' => [' a , b ', ['a', 'b']],
			'empties dropped and reindexed' => [',a,, ,b,', ['a', 'b']],
			'only separators' => [' , ,', []],
		];
	}

	/**
	 * The comma-separated app-config value is split, trimmed and stripped of empties, as a list.
	 *
	 * @param string   $configured The app-config value.
	 * @param string[] $expected   The expected groups.
	 *
	 * @return void
	 */
	#[DataProvider('configuredGroups')]
	public function testParsesConfiguredGroups(string $configured, array $expected): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())
			->method('getValueString')
			->with('openregister', OrganisationService::CONFIG_SYSTEM_READER_GROUPS, '')
			->willReturn($configured);

		$service = new OrganisationService(
			organisationMapper: $this->createMock(OrganisationMapper::class),
			users: new OrganisationUserServices(
				userSession: $this->createMock(IUserSession::class),
				session: $this->createMock(ISession::class),
				groupManager: $this->createMock(IGroupManager::class),
				userManager: $this->createMock(IUserManager::class)
			),
			platform: new OrganisationPlatformServices(
				config: $this->createMock(IConfig::class),
				appConfig: $appConfig,
				logger: $this->createMock(LoggerInterface::class),
				settingsService: $this->createMock(SettingsService::class)
			)
		);

		$this->assertSame($expected, $service->getSystemReaderGroups());
	}
}
