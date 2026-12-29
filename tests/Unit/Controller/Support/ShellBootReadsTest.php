<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\SetupStatusReader;
use OCA\OpenRegister\Controller\Support\ShellAppReads;
use OCA\OpenRegister\Controller\Support\ShellBootReads;
use OCA\OpenRegister\Controller\Support\ShellUserReads;
use OCA\OpenRegister\Controller\UiController;
use OCA\OpenRegister\Search\Controller\DashboardController;
use OCA\OpenRegister\Search\Controller\Support\DashboardControllerServices;
use OCA\OpenRegister\Search\Service\DashboardService;
use OCA\OpenRegister\Kernel\Contracts\Core\DemoDataServiceInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use RuntimeException;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ShellBootReadsTest extends TestCase {
	private IInitialState&MockObject $initialState;

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private IConfig&MockObject $config;

	private IAppConfig&MockObject $appConfig;

	/**
	 * What the page was given, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $provided = [];

	protected function setUp(): void {
		parent::setUp();
		$this->initialState = $this->createMock(IInitialState::class);
		$this->initialState->method('provideInitialState')->willReturnCallback(function (string $key, $data): void {
			$this->provided[$key] = $data;
		});
		$this->userSession  = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->config       = $this->createMock(IConfig::class);
		$this->appConfig    = $this->createMock(IAppConfig::class);
	}

	private function reads(?OrganisationServiceInterface $organisations=null): ShellBootReads {
		$demo = $this->createMock(DemoDataServiceInterface::class);
		$demo->method('listChoices')->willReturn([['id' => 'gemeente', 'label' => 'Gemeente']]);

		$logger = $this->createMock(LoggerInterface::class);

		return new ShellBootReads(
			$this->initialState,
			$this->userSession,
			new ShellUserReads($this->config, $this->groupManager, new SetupStatusReader($this->appConfig, $demo)),
			new ShellAppReads($this->config, $organisations, $logger)
		);
	}

	private function signIn(string $uid, bool $admin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->with($uid)->willReturn($admin);
	}

	/**
	 * The stored values, keyed as PreferencesUserValues stores them.
	 *
	 * @param array<string, string> $stored Stored key => value.
	 */
	private function storedPreferences(array $stored): void {
		// IConfig::getUserKeys has no return type, so an unstubbed mock answers null.
		$this->config->method('getUserKeys')->willReturnCallback(
			static fn (string $uid, string $app) => ($app === 'openregister' ? array_keys($stored) : [])
		);
		$this->config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, $default = '') => ($app === 'openregister' ? ($stored[$key] ?? $default) : $default)
		);
	}

	public function testAGuestPageCarriesNothing(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->reads()->provide();

		$this->assertSame([], $this->provided);
	}

	public function testAUserPageCarriesTheWalkthroughPreferencesTheEndpointWouldAnswer(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences(['pref_walkthroughseenversion' => '2.1.0', 'pref_walkthroughseenversion-progress' => '{"tourId":"main","index":2}']);

		$this->reads()->provide();

		$this->assertSame(['seen' => '2.1.0', 'progress' => '{"tourId":"main","index":2}'], $this->provided['walkthrough_preferences']);
	}

	public function testAnUnsetPreferenceIsCarriedAsNullSoTheShellKnowsItWasNeverSeen(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);

		$this->reads()->provide();

		$this->assertSame(['seen' => null, 'progress' => null], $this->provided['walkthrough_preferences']);
	}

	/**
	 * @spec openspec/changes/user-preferences-in-the-page/specs/apphost-boilerplate/spec.md#requirement-an-app-page-carries-the-readers-preferences
	 */
	public function testAUserPageCarriesEveryStoredPreferenceUnderItsStoredKey(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences(['pref_columnsregisters' => '{"columns":["title"],"pinned":1}', 'pref_cnlandingpage' => '"Schemas"', 'some_other_setting' => 'x', 'pref_' => 'y']);

		$this->reads()->provide();

		$this->assertEquals(
			['values' => (object) ['columnsregisters' => '{"columns":["title"],"pinned":1}', 'cnlandingpage' => '"Schemas"']],
			$this->provided['user_preferences']
		);
	}

	public function testAnEmptyStoredPreferenceIsLeftOutSoItReadsAsUnset(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences(['pref_cleared' => '', 'pref_cnlandingpage' => '"Schemas"']);

		$this->reads()->provide();

		$this->assertEquals(['values' => (object) ['cnlandingpage' => '"Schemas"']], $this->provided['user_preferences']);
	}

	/**
	 * @spec openspec/changes/user-preferences-in-the-page/specs/apphost-boilerplate/spec.md#requirement-an-app-page-carries-the-readers-preferences
	 */
	public function testAReaderWithoutPreferencesGetsAnEmptyObjectSoEveryKeyReadsAsUnset(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);

		$this->reads()->provide();

		$this->assertSame('{"values":{}}', json_encode($this->provided['user_preferences']));
	}

	/**
	 * @spec openspec/changes/user-preferences-in-the-page/specs/apphost-boilerplate/spec.md#requirement-an-app-page-carries-the-readers-preferences
	 */
	public function testPreferencesPastTheSizeCapAreLeftOutSoTheAppAsksForEach(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences(['pref_notepad' => str_repeat('a', ShellBootReads::PREFERENCES_MAX_BYTES), 'pref_columnsregisters' => '{}']);

		$this->reads()->provide();

		$this->assertArrayNotHasKey('user_preferences', $this->provided);
		$this->assertArrayHasKey('walkthrough_preferences', $this->provided);
	}

	public function testANonAdminPageLeavesTheAdminOnlySetupStatusOut(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);

		$this->reads()->provide();

		$this->assertArrayNotHasKey('setup_status', $this->provided);
	}

	public function testAnAdminPageCarriesTheSetupStatusDocument(): void {
		$this->signIn('admin', true);
		$this->storedPreferences([]);
		$this->appConfig->method('getValueString')->willReturnMap([
			['openregister', 'demo_data_decided', '', false, 'skipped'],
			['openregister', 'demo_dataset', '', false, ''],
		]);

		$this->reads()->provide();

		$this->assertSame(
			[
				'version'     => 1,
				'completed'   => true,
				'datasets'    => [['id' => 'gemeente', 'label' => 'Gemeente']],
				'exampleSets' => [],
				'steps'       => ['welcome' => ['done' => true], 'demo-data' => ['done' => true], 'example-sets' => ['done' => true], 'done' => ['done' => true]],
			],
			$this->provided['setup_status']
		);
	}

	/**
	 * Store the roadmap opt-out as the app config holds it.
	 *
	 * @param string|\Throwable $stored The stored value, or what the read throws.
	 */
	private function roadmapFlag(string|\Throwable $stored): void {
		$stub = $this->config->method('getAppValue')
			->with('openregister', 'features_roadmap_enabled', '1');
		if ($stored instanceof \Throwable) {
			$stub->willThrowException($stored);
		} else {
			$stub->willReturn($stored);
		}
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function roadmapFlagValues(): array {
		return [
			'absent reads as the default' => ['1', false],
			'off as occ stores a boolean' => ['0', true],
			'off as the OCS config API stores it' => ['false', true],
			'on spelled out' => ['true', false],
			'on in capitals' => ['YES', false],
			'an unknown word is off, as getValueBool reads it' => ['maybe', true],
		];
	}

	#[DataProvider('roadmapFlagValues')]
	public function testTheRoadmapOptOutIsCarriedAsGetValueBoolWouldReadIt(string $stored, bool $disabled): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$this->roadmapFlag($stored);

		$this->reads()->provide();

		$this->assertSame($disabled, $this->provided['features_roadmap_disabled']);
	}

	public function testAFailedRoadmapReadIsLeftOutAndTheOtherReadsStay(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$this->roadmapFlag(new \RuntimeException('config down'));

		$this->reads()->provide();

		$this->assertArrayNotHasKey('features_roadmap_disabled', $this->provided);
		$this->assertArrayHasKey('walkthrough_preferences', $this->provided);
	}

	/**
	 * While the page is on, the shipped features manifest is carried (#2412).
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 *
	 * @return void
	 */
	public function testAnEnabledRoadmapCarriesTheShippedFeaturesManifest(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$this->roadmapFlag('1');

		$this->reads()->provide();

		$shipped = json_decode((string) file_get_contents(dirname(__DIR__, 4).'/'.ShellBootReads::FEATURES_MANIFEST), true);
		$this->assertNotSame([], $shipped);
		$this->assertSame($shipped, $this->provided['features_roadmap_features']);
	}

	/**
	 * A disabled page carries no features list.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 *
	 * @return void
	 */
	public function testADisabledRoadmapCarriesNoFeatures(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$this->roadmapFlag('0');

		$this->reads()->provide();

		$this->assertArrayNotHasKey('features_roadmap_features', $this->provided);
	}

	/**
	 * A missing or malformed manifest is left out, so the tab shows its empty state.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 *
	 * @return void
	 */
	public function testAMissingOrMalformedManifestIsLeftOut(): void {
		$root = sys_get_temp_dir().'/or-features-'.bin2hex(random_bytes(4));
		mkdir($root.'/docs', 0777, true);

		$this->reads()->provideFeaturesManifest($root);
		file_put_contents($root.'/'.ShellBootReads::FEATURES_MANIFEST, '{"not": "a list"}');
		$this->reads()->provideFeaturesManifest($root);
		unlink($root.'/'.ShellBootReads::FEATURES_MANIFEST);
		rmdir($root.'/docs');
		rmdir($root);

		$this->assertArrayNotHasKey('features_roadmap_features', $this->provided);
	}

	/**
	 * A well-formed manifest under the given app root is carried as the features list.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 *
	 * @return void
	 */
	public function testAWellFormedManifestUnderTheGivenRootIsCarried(): void {
		$root = sys_get_temp_dir().'/or-features-'.bin2hex(random_bytes(4));
		mkdir($root.'/docs', 0777, true);
		file_put_contents($root.'/'.ShellBootReads::FEATURES_MANIFEST, '[{"id":"tabs"},{"id":"search"}]');

		$this->reads()->provideFeaturesManifest($root);
		unlink($root.'/'.ShellBootReads::FEATURES_MANIFEST);
		rmdir($root.'/docs');
		rmdir($root);

		$this->assertSame([['id' => 'tabs'], ['id' => 'search']], $this->provided['features_roadmap_features']);
	}

	public function testAGuestPageDoesNotReadTheRoadmapFlag(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->config->expects($this->never())->method('getAppValue');

		$this->reads()->provide();

		$this->assertSame([], $this->provided);
	}

	public function testAUserPageCarriesWhatGetOrganisationsWouldAnswer(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$stats = [
			'total'   => 1,
			'active'  => ['uuid' => 'org-1', 'name' => 'Default Organisation'],
			'results' => [['uuid' => 'org-1', 'name' => 'Default Organisation']],
		];
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->expects($this->once())->method('getUserOrganisationStats')->willReturn($stats);

		$this->reads($organisations)->provide();

		$this->assertSame($stats, $this->provided['organisations']);
	}

	public function testAFailedOrganisationsReadIsLeftOutAndTheOtherReadsStay(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('getUserOrganisationStats')->willThrowException(new RuntimeException('database gone'));

		$this->reads($organisations)->provide();

		$this->assertArrayNotHasKey('organisations', $this->provided);
		$this->assertArrayHasKey('walkthrough_preferences', $this->provided);
	}

	public function testAGuestPageDoesNotReadOrganisations(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->expects($this->never())->method('getUserOrganisationStats');

		$this->reads($organisations)->provide();

		$this->assertSame([], $this->provided);
	}

	public function testTheSpaRenderProvidesTheReads(): void {
		$this->signIn('admin', true);
		$this->storedPreferences([]);

		$response = (new UiController('openregister', $this->createMock(IRequest::class), $this->reads()))->registers();

		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame(['walkthrough_preferences', 'user_preferences', 'features_roadmap_disabled', 'setup_status'], array_keys($this->provided));
	}

	public function testTheSpaRenderWithoutReadsStillRenders(): void {
		$response = (new UiController('openregister', $this->createMock(IRequest::class)))->registers();

		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame([], $this->provided);
	}

	public function testTheDashboardRenderProvidesTheReads(): void {
		$this->signIn('pieter', false);
		$this->storedPreferences([]);
		$services = new DashboardControllerServices(
			$this->createMock(DashboardService::class),
			new ControllerSession($this->userSession, $this->groupManager, $this->createMock(LoggerInterface::class)),
			$this->reads()
		);

		$response = (new DashboardController($this->createMock(IRequest::class), $services))->page();

		$this->assertSame('index', $response->getTemplateName());
		$this->assertSame(['walkthrough_preferences', 'user_preferences', 'features_roadmap_disabled'], array_keys($this->provided));
	}
}
