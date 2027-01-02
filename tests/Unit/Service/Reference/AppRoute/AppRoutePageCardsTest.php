<?php

/**
 * Tests for AppRoutePageCards
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference\AppRoute;

use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRoutePageCards;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the page card of a link to a pipelinq list page.
 */
#[CoversClass(AppRoutePageCards::class)]
final class AppRoutePageCardsTest extends TestCase {

	private const UUID = '0b6f2c1e-3c2d-4a8f-9d2e-1f3a4b5c6d7e';

	/**
	 * A temporary app directory holding src/manifest.json.
	 *
	 * @var string
	 */
	private string $appPath = '';

	/**
	 * Write a pipelinq manifest with a Leads list page and a lead deep link.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appPath = sys_get_temp_dir().'/or-page-cards-'.uniqid();
		mkdir($this->appPath.'/src', 0777, true);
		$manifest = [
			'deepLinks' => [['registerSlug' => 'pipelinq', 'schemaSlug' => 'lead', 'urlTemplate' => '/apps/pipelinq/leads/{uuid}']],
			'pages'     => [
				['id' => 'leads', 'type' => 'index', 'title' => 'Leads', 'route' => '/leads'],
				['id' => 'settings', 'type' => 'custom', 'title' => 'Settings', 'route' => '/settings', 'permission' => 'admin'],
				['id' => 'reports', 'type' => 'custom', 'title' => 'Reports', 'route' => '/reports', 'permission' => 'reports.read'],
			],
		];
		file_put_contents($this->appPath.'/src/manifest.json', json_encode($manifest));
	}//end setUp()

	/**
	 * Remove the temporary app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink($this->appPath.'/src/manifest.json');
		@rmdir($this->appPath.'/src');
		@rmdir($this->appPath);
	}//end tearDown()

	/**
	 * The card builder over an app manager where pipelinq is enabled for the user or not.
	 *
	 * @param bool $enabledForUser Whether pipelinq is enabled for the viewer.
	 * @param bool $admin          Whether the viewer is an admin.
	 *
	 * @return AppRoutePageCards
	 */
	private function cards(bool $enabledForUser=true, bool $admin=false): AppRoutePageCards {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $app): bool => $app === 'pipelinq');
		$apps->method('isEnabledForUser')->willReturn($enabledForUser);
		$apps->method('getAppPath')->willReturn($this->appPath);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$apps->method('getAppInfo')->willReturn(['name' => 'Pipelinq']);
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createStub(type: ICache::class));
		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class));

		$l10n = $this->createStub(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);
		$l10nFactory = $this->createStub(type: IFactory::class);
		$l10nFactory->method('get')->willReturn($l10n);
		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('imagePath')->willReturnCallback(static fn (string $app, string $image): string => '/apps/'.$app.'/img/'.$image);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://cloud.example.com'.$url);

		$groups = $this->createStub(type: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new AppRoutePageCards(indexes: $indexes, appManager: $apps, l10nFactory: $l10nFactory, urlGenerator: $urls, groupManager: $groups);
	}//end cards()

	/**
	 * A list page shows its translated title, the app's name and the app's icon.
	 *
	 * @return void
	 */
	public function testAListPageShowsAPageCard(): void {
		$card = $this->cards()->card(path: '/apps/pipelinq/leads', user: $this->createStub(type: IUser::class));

		self::assertSame(
			expected: [
				'denied'      => false,
				'appId'       => 'pipelinq',
				'title'       => 'nl:Leads',
				'description' => 'Pipelinq',
				'icon'        => 'https://cloud.example.com/apps/pipelinq/img/app.svg',
			],
			actual: $card
		);
	}//end testAListPageShowsAPageCard()

	/**
	 * A user the app is not enabled for, and an anonymous visitor, are denied.
	 *
	 * @return void
	 */
	public function testAPageTheUserMayNotOpenIsDenied(): void {
		$user = $this->createStub(type: IUser::class);

		self::assertSame(expected: ['denied' => true], actual: $this->cards(enabledForUser: false)->card(path: '/apps/pipelinq/leads', user: $user));
		self::assertSame(expected: ['denied' => true], actual: $this->cards()->card(path: '/apps/pipelinq/leads', user: null));
	}//end testAPageTheUserMayNotOpenIsDenied()

	/**
	 * A page declaring `permission: admin` shows its card to an admin and the "No access" card to anyone else.
	 *
	 * @return void
	 */
	public function testAnAdminOnlyPageAdmitsOnlyAnAdmin(): void {
		$user = $this->createStub(type: IUser::class);

		self::assertSame(expected: ['denied' => true], actual: $this->cards()->card(path: '/apps/pipelinq/settings', user: $user));
		self::assertSame(expected: 'nl:Settings', actual: $this->cards(admin: true)->card(path: '/apps/pipelinq/settings', user: $user)['title'] ?? null);
	}//end testAnAdminOnlyPageAdmitsOnlyAnAdmin()

	/**
	 * A permission only the app's frontend knows fails closed, for an admin too.
	 *
	 * @return void
	 */
	public function testAnUnknownPermissionFailsClosed(): void {
		$user = $this->createStub(type: IUser::class);

		self::assertSame(expected: ['denied' => true], actual: $this->cards(admin: true)->card(path: '/apps/pipelinq/reports', user: $user));
	}//end testAnUnknownPermissionFailsClosed()

	/**
	 * An object link is not a page.
	 *
	 * @return void
	 */
	public function testAnObjectLinkIsNoPage(): void {
		self::assertNull(actual: $this->cards()->card(path: '/apps/pipelinq/leads/'.self::UUID, user: $this->createStub(type: IUser::class)));
	}//end testAnObjectLinkIsNoPage()
}//end class
