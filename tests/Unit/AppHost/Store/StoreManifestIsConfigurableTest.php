<?php

/**
 * Direct tests for StoreManifest::isConfigurable(): only a key the manifest's store block lists under
 * `configurable` may be written; no list means nothing is configurable.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Store\StoreManifest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\Store\StoreManifest::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreInstallTarget::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreManifestCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreManifestContent::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreManifestDiscovery::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreManifestPermissions::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Store\StoreManifestTarget::class)]
final class StoreManifestIsConfigurableTest extends TestCase {

	/**
	 * A store manifest whose block lists the given configurable entries.
	 *
	 * @param mixed $configurable The `configurable` entry, or null to leave it out.
	 *
	 * @return StoreManifest
	 */
	private static function manifest(mixed $configurable): StoreManifest {
		$block = [];
		if ($configurable !== null) {
			$block['configurable'] = $configurable;
		}

		return StoreManifest::fromManifest('myapp', ['store' => $block]);
	}

	/**
	 * A listed key is configurable, matched exactly.
	 *
	 * @return void
	 */
	public function testAListedKeyIsConfigurableExactly(): void {
		$manifest = self::manifest(['registryUrl', 'topics']);

		$this->assertTrue($manifest->isConfigurable('registryUrl'));
		$this->assertTrue($manifest->isConfigurable('topics'));
		$this->assertFalse($manifest->isConfigurable('registryurl'));
		$this->assertFalse($manifest->isConfigurable(' topics'));
		$this->assertFalse($manifest->isConfigurable('source'));
	}

	/**
	 * The empty key is never configurable, even when an entry would trim to it.
	 *
	 * @return void
	 */
	public function testTheEmptyKeyIsNeverConfigurable(): void {
		$this->assertFalse(self::manifest(['registryUrl', ''])->isConfigurable(''));
		$this->assertFalse(self::manifest(['  '])->isConfigurable(''));
	}

	/**
	 * Without a list, or with one that holds no usable string, nothing is configurable.
	 *
	 * @return void
	 */
	public function testWithoutAListNothingIsConfigurable(): void {
		$this->assertFalse(self::manifest(null)->isConfigurable('registryUrl'));
		$this->assertFalse(self::manifest([])->isConfigurable('registryUrl'));
		$this->assertFalse(self::manifest('registryUrl')->isConfigurable('registryUrl'));
		$this->assertFalse(self::manifest([7, null, '   '])->isConfigurable('7'));
	}

	/**
	 * Blank and non-string entries are skipped while the usable ones still count.
	 *
	 * @return void
	 */
	public function testUnusableEntriesAreSkipped(): void {
		$manifest = self::manifest([7, 'topics', ' ', ['registryUrl']]);

		$this->assertTrue($manifest->isConfigurable('topics'));
		$this->assertFalse($manifest->isConfigurable('registryUrl'));
	}

	/**
	 * A store without a manifest block configures nothing.
	 *
	 * @return void
	 */
	public function testNoStoreBlockConfiguresNothing(): void {
		$manifest = StoreManifest::fromManifest('myapp', []);

		$this->assertFalse($manifest->enabled);
		$this->assertFalse($manifest->isConfigurable('registryUrl'));
	}

	/**
	 * Declared shareable types select federated discovery, in declaration order; none keeps the objects API.
	 *
	 * @return void
	 */
	public function testDeclaredTypesSelectFederatedDiscovery(): void {
		$federated = StoreManifest::fromManifest('larpinq', ['store' => ['types' => ['configuration', '', 'flow', 7]]]);
		$plain     = StoreManifest::fromManifest('larpinq', ['store' => []]);

		$this->assertSame(['configuration', 'flow'], $federated->declaredTypes());
		$this->assertTrue($federated->isFederated());
		$this->assertSame([], $plain->declaredTypes());
		$this->assertFalse($plain->isFederated());
	}

	/**
	 * A github source with no topics is malformed, so the store reports itself
	 * disabled; one topic enables it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#scenario-a-github-source-with-no-topics-is-malformed
	 */
	public function testAGithubSourceWithNoTopicsIsDisabled(): void {
		$empty = StoreManifest::fromManifest('myapp', ['store' => ['source' => 'github', 'topics' => []]]);
		$named = StoreManifest::fromManifest('myapp', ['store' => ['source' => 'github', 'topics' => ['myapp-store']]]);

		$this->assertFalse($empty->enabled);
		$this->assertTrue($named->enabled);
	}//end testAGithubSourceWithNoTopicsIsDisabled()
}//end class
