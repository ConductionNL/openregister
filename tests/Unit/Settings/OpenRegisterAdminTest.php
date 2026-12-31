<?php

/**
 * OpenRegisterAdminTest
 *
 * Unit tests for the OpenRegisterAdmin settings class.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use OCA\OpenRegister\Settings\OpenRegisterAdmin;
use OCA\OpenRegister\Settings\PushStatusSources;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for OpenRegisterAdmin settings.
 */
#[CoversClass(OpenRegisterAdmin::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Settings\PushStatusSources::class)]
class OpenRegisterAdminTest extends TestCase {

	private OpenRegisterAdmin $admin;

	/**
	 * @var IConfig&MockObject
	 */
	private IConfig $config;

	/**
	 * @var IAppManager&MockObject
	 */
	private IAppManager $appManager;

	/**
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * @var IInitialState&MockObject
	 */
	private IInitialState $initialState;

	/**
	 * Set up mocks and admin instance before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->config = $this->createMock(IConfig::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->initialState = $this->createMock(IInitialState::class);

		$this->admin = new OpenRegisterAdmin(
			$this->config,
			new PushStatusSources(appManager: $this->appManager, appConfig: $this->appConfig),
			$this->initialState
		);
	}//end setUp()

	/**
	 * Test that getForm() returns a TemplateResponse for the settings/admin template, and that
	 * without notify_push the push status is `not_installed`, read from the app manager alone.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-push-status-detection-must-use-iappmanager-and-appconfig--never-instantiate-iqueue
	 *
	 * @return void
	 */
	public function testGetForm(): void {
		$this->config->expects($this->once())
			->method('getSystemValue')
			->with('open_register_setting', true)
			->willReturn(true);

		// notify_push not installed — pushStatus = 'not_installed'.
		$this->appManager->method('isInstalled')->with('notify_push')->willReturn(false);
		$this->initialState->expects($this->once())->method('provideInitialState');

		$result = $this->admin->getForm();

		$this->assertInstanceOf(TemplateResponse::class, $result);
		$this->assertSame('settings/admin', $result->getTemplateName());
		$this->assertSame('not_installed', $result->getParams()['pushStatus']);
	}//end testGetForm()

	/**
	 * Test that getSection() returns 'openregister'.
	 *
	 * @return void
	 */
	public function testGetSection(): void {
		$this->assertSame('openregister', $this->admin->getSection());
	}//end testGetSection()

	/**
	 * Test that getPriority() returns 11.
	 *
	 * @return void
	 */
	public function testGetPriority(): void {
		$this->assertSame(11, $this->admin->getPriority());
	}//end testGetPriority()

	/**
	 * Test getForm() when the system setting is false.
	 *
	 * @return void
	 */
	public function testGetFormWithFalseSetting(): void {
		$this->config->method('getSystemValue')
			->with('open_register_setting', true)
			->willReturn(false);

		$this->appManager->method('isInstalled')->with('notify_push')->willReturn(false);
		$this->initialState->method('provideInitialState');

		$result = $this->admin->getForm();

		$this->assertInstanceOf(TemplateResponse::class, $result);
		$this->assertSame('settings/admin', $result->getTemplateName());
		$this->assertFalse($result->getParams()['mySetting']);
	}//end testGetFormWithFalseSetting()

	/**
	 * With notify_push installed the status is active once a push got through, else unreachable.
	 *
	 * @return void
	 */
	public function testThePushStatusOfAnInstalledNotifyPush(): void {
		$this->appManager->method('isInstalled')->with('notify_push')->willReturn(true);
		$this->appConfig->method('getValueString')->with('openregister', 'push_available', '')->willReturnOnConsecutiveCalls('1', '', '0');
		$provided = [];
		$this->initialState->method('provideInitialState')->willReturnCallback(
			static function (string $key, mixed $value) use (&$provided): void {
				$provided[] = [$key, $value];
			}
		);

		$this->assertSame('active', $this->admin->getForm()->getParams()['pushStatus']);
		$this->assertSame('unreachable', $this->admin->getForm()->getParams()['pushStatus']);
		$this->assertSame('unreachable', $this->admin->getForm()->getParams()['pushStatus']);
		$this->assertSame([['push_status', 'active'], ['push_status', 'unreachable'], ['push_status', 'unreachable']], $provided);
	}//end testThePushStatusOfAnInstalledNotifyPush()

	/**
	 * The page binds no delegation name: only full administrators reach it.
	 *
	 * @return void
	 */
	public function testThePageHasNoDelegationName(): void {
		$this->assertNull($this->admin->getName());
	}//end testThePageHasNoDelegationName()
}//end class
