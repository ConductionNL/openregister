<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\ConfigLookup}: the config key it names and its request-scoped cache key.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ConfigLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;

/**
 * A lookup names its app-config key for diagnostics and keys its cache on app, key and tenant.
 */
#[CoversClass(ConfigLookup::class)]
#[UsesClass(ResolverConfigKey::class)]
class ConfigLookupTest extends TestCase {

	/**
	 * The lookup names its app and config key for resolver diagnostics.
	 *
	 * @return void
	 */
	public function testKeyNamesTheAppAndTheConfigKey(): void {
		$key = (new ConfigLookup(appId: 'opencatalogi', configKey: 'publication_register'))->key();

		$this->assertSame(expected: 'opencatalogi', actual: $key->appId);
		$this->assertSame(expected: 'publication_register', actual: $key->configKey);
	}//end testKeyNamesTheAppAndTheConfigKey()

	/**
	 * The cache key is app, config key and tenant.
	 *
	 * @return void
	 */
	public function testCacheKeyJoinsAppConfigKeyAndTenant(): void {
		$lookup = new ConfigLookup(appId: 'opencatalogi', configKey: 'publication_register', organisationUuid: 'org-1');

		$this->assertSame(expected: 'opencatalogi:publication_register:org-1', actual: $lookup->cacheKey());
	}//end testCacheKeyJoinsAppConfigKeyAndTenant()

	/**
	 * Without an explicit tenant the cache key ends with an empty tenant part.
	 *
	 * @return void
	 */
	public function testCacheKeyEndsEmptyWithoutAnExplicitTenant(): void {
		$lookup = new ConfigLookup(appId: 'opencatalogi', configKey: 'publication_register', default: 'fallback');

		$this->assertSame(expected: 'opencatalogi:publication_register:', actual: $lookup->cacheKey());
	}//end testCacheKeyEndsEmptyWithoutAnExplicitTenant()

	/**
	 * Two tenants never share a cache key.
	 *
	 * @return void
	 */
	public function testTheTenantSeparatesTwoCacheKeysOfTheSameConfig(): void {
		$one = new ConfigLookup(appId: 'a', configKey: 'k', organisationUuid: 'org-1');
		$two = new ConfigLookup(appId: 'a', configKey: 'k', organisationUuid: 'org-2');

		$this->assertNotSame(expected: $one->cacheKey(), actual: $two->cacheKey());
	}//end testTheTenantSeparatesTwoCacheKeysOfTheSameConfig()

	/**
	 * The fallback and tenant come back as given.
	 *
	 * @return void
	 */
	public function testTheHeldValuesComeBackUnchanged(): void {
		$lookup = new ConfigLookup(appId: 'a', configKey: 'k', default: 'fallback', organisationUuid: 'org-1');

		$this->assertSame(expected: 'fallback', actual: $lookup->default);
		$this->assertSame(expected: 'org-1', actual: $lookup->organisationUuid);
	}//end testTheHeldValuesComeBackUnchanged()
}//end class
