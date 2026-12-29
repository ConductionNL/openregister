<?php

/**
 * Unit tests for SemanticProviderViewer: the caller's cached provider list and the state of an app for them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\SemanticProviderCatalogue;
use OCA\OpenRegister\Service\SemanticProviderViewer;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The list is cached per user for the catalogue's TTL, a missing cache caches nothing, and app state comes from the app manager.
 *
 * @spec openspec/changes/cross-app-semantic-references/tasks.md#task-4.1
 */
#[CoversClass(SemanticProviderViewer::class)]
final class SemanticProviderViewerTest extends TestCase {

	/**
	 * The cache store.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * A list remembered for one user is cached under that user's key for the TTL, and not seen by another.
	 *
	 * @return void
	 */
	public function testAListIsCachedPerUser(): void {
		$alice = $this->viewer(uid: 'alice');
		$rows  = [['uri' => 'https://schema.org/Person']];

		$this->assertNull($alice->cached());
		$alice->remember(rows: $rows);

		$this->assertSame(['providers:alice' => [$rows, SemanticProviderCatalogue::TTL]], $this->store);
		$this->assertSame($rows, $alice->cached());
		$this->assertNull($this->viewer(uid: 'bob')->cached());
		$this->assertNull($this->viewer(uid: null)->cached(), 'An anonymous caller has a key of its own.');
	}//end testAListIsCachedPerUser()

	/**
	 * Forgetting drops every user's list.
	 *
	 * @return void
	 */
	public function testForgettingDropsEveryList(): void {
		$this->viewer(uid: 'alice')->remember(rows: [['uri' => 'a']]);
		$this->viewer(uid: 'bob')->remember(rows: [['uri' => 'b']]);

		$this->viewer(uid: 'alice')->forget();

		$this->assertSame([], $this->store);
		$this->assertNull($this->viewer(uid: 'bob')->cached());
	}//end testForgettingDropsEveryList()

	/**
	 * Without a distributed cache nothing is cached and nothing fails.
	 *
	 * @return void
	 */
	public function testWithoutACacheNothingIsCached(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('no memcache'));
		$viewer = new SemanticProviderViewer($this->createMock(IAppManager::class), $this->session(uid: 'alice'), $factory);

		$viewer->remember(rows: [['uri' => 'a']]);
		$viewer->forget();

		$this->assertFalse($viewer->caches());
		$this->assertNull($viewer->cached());
	}//end testWithoutACacheNothingIsCached()

	/**
	 * Whether an app is enabled or installed is the app manager's answer.
	 *
	 * @return void
	 */
	public function testAppStateComesFromTheAppManager(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(static fn (string $app): bool => $app === 'pipelinq');
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $app !== 'missing');
		$viewer = new SemanticProviderViewer($apps, $this->session(uid: 'alice'), $this->factory());

		$this->assertTrue($viewer->caches());
		$this->assertTrue($viewer->appEnabled(appId: 'pipelinq'));
		$this->assertFalse($viewer->appEnabled(appId: 'dossiq'));
		$this->assertTrue($viewer->appInstalled(appId: 'dossiq'));
		$this->assertFalse($viewer->appInstalled(appId: 'missing'));
	}//end testAppStateComesFromTheAppManager()

	/**
	 * A viewer for a user over the shared store.
	 *
	 * @param string|null $uid The user id, or null for nobody signed in.
	 *
	 * @return SemanticProviderViewer
	 */
	private function viewer(?string $uid): SemanticProviderViewer {
		return new SemanticProviderViewer($this->createMock(IAppManager::class), $this->session(uid: $uid), $this->factory());
	}//end viewer()

	/**
	 * A session for a user.
	 *
	 * @param string|null $uid The user id, or null for nobody signed in.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * A cache factory over this test's store; a stored value keeps its TTL beside it.
	 *
	 * @return ICacheFactory
	 */
	private function factory(): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => ($this->store[$key][0] ?? null));
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value, int $ttl): bool {
			$this->store[$key] = [$value, $ttl];
			return true;
		});
		$cache->method('clear')->willReturnCallback(function (): bool {
			$this->store = [];
			return true;
		});
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->with(SemanticProviderCatalogue::CACHE_PREFIX)->willReturn($cache);
		return $factory;
	}//end factory()
}//end class
