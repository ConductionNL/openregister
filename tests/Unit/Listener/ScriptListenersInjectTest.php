<?php

/**
 * The injecting halves of the Files, Mail and Talk script listeners.
 *
 * The other tests of these listeners prove when they stay silent. These prove
 * what they queue once the page qualifies: the webpack entry the Files and Mail
 * sidebars ask for (resolved through the entrypoints manifest, seeded into the
 * loader's cache under the path its default js/ folder resolves to), the Mail
 * sidebar's stylesheet, and Talk's single script. The compiled bundle is not in
 * a source checkout, so the listeners' file_exists() guard is answered through
 * the OCA\OpenRegister\Listener function shadow. Util's script and style lists
 * and the loader's cache are put back after every test.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Listener\FilesSidebarListener;
use OCA\OpenRegister\Listener\MailAppScriptListener;
use OCA\OpenRegister\Listener\TalkAppScriptListener;
use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Util;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;

/**
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-mail-app-script-injection-via-event-listener
 * @spec openspec/specs/file-actions/spec.md#requirement-a-talk-action-saves-a-conversation-to-a-register-object
 */
#[CoversClass(\OCA\OpenRegister\Listener\FilesSidebarListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\MailAppScriptListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\TalkAppScriptListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\EntryScripts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScriptManifestLoader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterListing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FilesSidebarListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\MailAppScriptListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\TalkAppScriptListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\EntryScripts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ScriptManifestLoader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ScriptListenersInjectTest extends TestCase {

	private const FILES_EVENT = 'OCA\Files\Event\LoadAdditionalScriptsEvent';

	/** @var ReflectionProperty OCP\Util's script list. */
	private ReflectionProperty $scripts;

	/** @var ReflectionProperty The loader's manifest cache. */
	private ReflectionProperty $cache;

	/** @var array<string, mixed> */
	private array $scriptsBefore = [];

	/** @var array<string, mixed> */
	private array $cacheBefore = [];

	/** @var string[] */
	private array $stylesBefore = [];

	/** @var string[] Paths the listeners asked file_exists() about. */
	private array $probed = [];

	protected function setUp(): void {
		parent::setUp();
		$this->scripts       = new ReflectionProperty(Util::class, 'scripts');
		$this->cache         = new ReflectionProperty(ScriptManifestLoader::class, 'manifestCache');
		$this->scriptsBefore = $this->scripts->getValue();
		$this->cacheBefore   = $this->cache->getValue();
		$this->stylesBefore  = \OC_Util::$styles;
		$this->scripts->setValue(null, []);
		\OC_Util::$styles = [];

		$directory = dirname((string) (new ReflectionClass(ScriptManifestLoader::class))->getFileName()).'/../../js';
		$cache     = $this->cacheBefore;
		$cache[$directory.'/openregister-entrypoints.json'] = [
			'filesSidebar' => ['vendors-files.js', 'openregister-filesSidebar.js'],
			'mailSidebar'  => ['vendors-mail.js', 'openregister-mail-sidebar.js'],
		];
		$this->cache->setValue(null, $cache);

		FunctionShadow::override('file_exists', function (array $args): bool {
			$this->probed[] = (string) $args[0];
			return true;
		});
	}//end setUp()

	protected function tearDown(): void {
		FunctionShadow::reset();
		$this->scripts->setValue(null, $this->scriptsBefore);
		$this->cache->setValue(null, $this->cacheBefore);
		\OC_Util::$styles = $this->stylesBefore;
		parent::tearDown();
	}//end tearDown()

	/**
	 * The bundle scripts queued for openregister (translations Util adds left out).
	 *
	 * @return string[]
	 */
	private function queued(): array {
		$scripts = ($this->scripts->getValue()['openregister'] ?? []);
		return array_values(array_filter($scripts, static fn (string $path): bool => str_starts_with($path, 'openregister/js/')));
	}//end queued()

	private function pageOf(string $app): BeforeTemplateRenderedEvent {
		$response = $this->createMock(TemplateResponse::class);
		$response->method('getApp')->willReturn($app);
		$event = $this->createMock(BeforeTemplateRenderedEvent::class);
		$event->method('getResponse')->willReturn($response);
		return $event;
	}//end pageOf()

	public function testTheFilesEventQueuesTheFilesSidebarEntryWhenItsBundleIsBuilt(): void {
		if (class_exists(self::FILES_EVENT) === false) {
			eval('namespace OCA\Files\Event; class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {}');
		}

		(new FilesSidebarListener())->handle(new (self::FILES_EVENT)());

		$this->assertSame(['openregister/js/vendors-files', 'openregister/js/openregister-filesSidebar'], $this->queued());
		$this->assertCount(1, $this->probed);
		$this->assertStringEndsWith('/js/openregister-filesSidebar.js', $this->probed[0]);
	}//end testTheFilesEventQueuesTheFilesSidebarEntryWhenItsBundleIsBuilt()

	public function testTheFilesEventQueuesNothingWhenTheBundleIsNotBuilt(): void {
		if (class_exists(self::FILES_EVENT) === false) {
			eval('namespace OCA\Files\Event; class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {}');
		}

		FunctionShadow::override('file_exists', static fn (): bool => false);

		(new FilesSidebarListener())->handle(new (self::FILES_EVENT)());

		$this->assertSame([], $this->queued());
	}//end testTheFilesEventQueuesNothingWhenTheBundleIsNotBuilt()

	public function testAMailUserWithARegisterGetsTheSidebarEntryAndItsStyle(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('mail-user');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->with('mail', $user)->willReturn(true);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findListed')->willReturn([new Register()]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('Mail sidebar script injected for user {user}', ['user' => 'mail-user']);

		(new MailAppScriptListener($apps, $session, $registers, $logger))->handle($this->pageOf(app: 'mail'));

		$this->assertSame(['openregister/js/vendors-mail', 'openregister/js/openregister-mail-sidebar'], $this->queued());
		$this->assertSame(['openregister/css/mail-sidebar'], \OC_Util::$styles);
		$this->assertCount(1, $this->probed);
		$this->assertStringEndsWith('/js/openregister-mail-sidebar.js', $this->probed[0]);
	}//end testAMailUserWithARegisterGetsTheSidebarEntryAndItsStyle()

	public function testTalksPageQueuesTheTalkActionsScriptForASignedInUserWithTalk(): void {
		$user    = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->with('spreed', $user)->willReturn(true);

		(new TalkAppScriptListener(appManager: $apps, userSession: $session))->handle($this->pageOf(app: 'spreed'));

		$this->assertSame(['openregister/js/openregister-talk-actions'], $this->queued());
	}//end testTalksPageQueuesTheTalkActionsScriptForASignedInUserWithTalk()

	public function testTalksPageQueuesNothingForAUserTalkIsNotEnabledFor(): void {
		$user    = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(false);

		(new TalkAppScriptListener(appManager: $apps, userSession: $session))->handle($this->pageOf(app: 'spreed'));

		$this->assertSame([], $this->queued());
	}//end testTalksPageQueuesNothingForAUserTalkIsNotEnabledFor()
}//end class
