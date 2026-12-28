<?php

/**
 * StoreSearchKey: what a kept store search answer is keyed on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\StoreSearchKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The key is the app id and a hash of the other parts, as StoreSearchCache always keyed it.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
#[CoversClass(StoreSearchKey::class)]
final class StoreSearchKeyTest extends TestCase {

	/**
	 * The key is scoped by the app and hashes the parts joined by a pipe.
	 *
	 * @return void
	 */
	public function testTheKeyIsTheAppAndAHashOfTheParts(): void {
		$key = new StoreSearchKey(appId: 'appstore', parts: ['q', 'zaak']);

		$this->assertSame(expected: 'appstore:'.hash(algo: 'xxh128', data: 'q|zaak'), actual: $key->cacheKey());
	}//end testTheKeyIsTheAppAndAHashOfTheParts()

	/**
	 * Other parts, or another app, give another key; equal ones give the same key.
	 *
	 * @return void
	 */
	public function testOtherPartsOrAnotherAppGiveAnotherKey(): void {
		$key = (new StoreSearchKey(appId: 'appstore', parts: ['q', 'zaak']))->cacheKey();

		$this->assertSame(expected: $key, actual: (new StoreSearchKey(appId: 'appstore', parts: ['q', 'zaak']))->cacheKey());
		$this->assertNotSame(expected: $key, actual: (new StoreSearchKey(appId: 'appstore', parts: ['q', 'besluit']))->cacheKey());
		$this->assertNotSame(expected: $key, actual: (new StoreSearchKey(appId: 'larpinq', parts: ['q', 'zaak']))->cacheKey());
	}//end testOtherPartsOrAnotherAppGiveAnotherKey()

	/**
	 * Without parts the key is the app and the hash of the empty string.
	 *
	 * @return void
	 */
	public function testWithoutPartsTheKeyHashesNothing(): void {
		$this->assertSame(expected: 'a:'.hash(algo: 'xxh128', data: ''), actual: (new StoreSearchKey(appId: 'a'))->cacheKey());
	}//end testWithoutPartsTheKeyHashesNothing()
}//end class
