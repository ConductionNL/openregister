<?php

/**
 * StoreSearchKinds Test
 *
 * The filter kinds a store search answers with: the app's own kinds, or the
 * type ids a federated store offers, and the names of those types.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/federated-config-sharing
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Controller\Support\StoreSearchKinds;
use OCA\OpenRegister\AppHost\Store\FederatedStoreCatalog;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Unit tests for StoreSearchKinds.
 */
class StoreSearchKindsTest extends TestCase {
	/**
	 * The catalogue that owns and names the types.
	 *
	 * @var FederatedStoreCatalog&MockObject
	 */
	private FederatedStoreCatalog&MockObject $catalog;

	/**
	 * The helper under test.
	 *
	 * @var StoreSearchKinds
	 */
	private StoreSearchKinds $kinds;

	/**
	 * Build the helper on a mocked catalogue.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->catalog = $this->createMock(originalClassName: FederatedStoreCatalog::class);
		$this->kinds   = new StoreSearchKinds(catalog: $this->catalog);
	}//end setUp()

	/**
	 * A store block for an app.
	 *
	 * @param array<string, mixed> $block The store block.
	 *
	 * @return StoreManifest
	 */
	private static function store(array $block): StoreManifest {
		return StoreManifest::fromManifest(appId: 'myapp', manifest: ['store' => $block]);
	}//end store()

	/**
	 * An app's own kinds win, also on a federated store, and get no names.
	 *
	 * @return void
	 */
	public function testOwnKindsWinAndGetNoNames(): void {
		$store = self::store(block: ['kinds' => ['register', 'schema'], 'types' => ['configuration']]);
		$this->catalog->expects($this->never())->method('ownedTypes');
		$this->catalog->expects($this->never())->method('typeNames');

		$kinds = $this->kinds->kinds(store: $store);

		$this->assertSame(expected: ['register', 'schema'], actual: $kinds);
		$this->assertEquals(expected: new stdClass(), actual: $this->kinds->names(store: $store, kinds: $kinds));
	}//end testOwnKindsWinAndGetNoNames()

	/**
	 * A store without kinds and without types answers with no kinds.
	 *
	 * @return void
	 */
	public function testObjectStoreWithoutKindsHasNone(): void {
		$store = self::store(block: []);

		$this->assertSame(expected: [], actual: $this->kinds->kinds(store: $store));
		$this->assertEquals(expected: new stdClass(), actual: $this->kinds->names(store: $store, kinds: []));
	}//end testObjectStoreWithoutKindsHasNone()

	/**
	 * A federated store offers only the declared types an installed app owns.
	 *
	 * @return void
	 */
	public function testFederatedStoreOffersTheOwnedTypes(): void {
		$store = self::store(block: ['types' => ['configuration', 'nldesign.theme']]);
		$this->catalog->method('ownedTypes')
			->with(['configuration', 'nldesign.theme'])
			->willReturn(['configuration']);

		$this->assertSame(expected: ['configuration'], actual: $this->kinds->kinds(store: $store));
	}//end testFederatedStoreOffersTheOwnedTypes()

	/**
	 * When no declared type is owned, the declared list is kept.
	 *
	 * @return void
	 */
	public function testFederatedStoreKeepsTheDeclaredTypesWhenNoneIsOwned(): void {
		$store = self::store(block: ['types' => ['configuration', 'flow']]);
		$this->catalog->method('ownedTypes')->willReturn([]);

		$this->assertSame(expected: ['configuration', 'flow'], actual: $this->kinds->offeredTypes(store: $store));
	}//end testFederatedStoreKeepsTheDeclaredTypesWhenNoneIsOwned()

	/**
	 * A store that declares no types offers none, without asking the catalogue.
	 *
	 * @return void
	 */
	public function testNoDeclaredTypesOffersNone(): void {
		$this->catalog->expects($this->never())->method('ownedTypes');

		$this->assertSame(expected: [], actual: $this->kinds->offeredTypes(store: self::store(block: [])));
	}//end testNoDeclaredTypesOffersNone()

	/**
	 * A federated store's kinds are named by the catalogue.
	 *
	 * @return void
	 */
	public function testFederatedKindsAreNamed(): void {
		$store = self::store(block: ['types' => ['nldesign.theme']]);
		$this->catalog->method('typeNames')
			->with(['nldesign.theme'])
			->willReturn(['nldesign.theme' => 'NL Design theme']);

		$this->assertSame(
			expected: ['nldesign.theme' => 'NL Design theme'],
			actual: $this->kinds->names(store: $store, kinds: ['nldesign.theme'])
		);
	}//end testFederatedKindsAreNamed()

	/**
	 * No names from the catalogue answer with an empty object, not a list.
	 *
	 * @return void
	 */
	public function testNoNamesAnswerWithAnEmptyObject(): void {
		$store = self::store(block: ['types' => ['flow']]);
		$this->catalog->method('typeNames')->willReturn([]);

		$this->assertEquals(expected: new stdClass(), actual: $this->kinds->names(store: $store, kinds: ['flow']));
	}//end testNoNamesAnswerWithAnEmptyObject()
}//end class
