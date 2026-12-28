<?php

/**
 * StoreInstallPlan and ResolvedStoreItem tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support;


use OCA\OpenRegister\AppHost\Controller\Support\ResolvedStoreItem;
use OCA\OpenRegister\AppHost\Controller\Support\StoreInstallPlan;
use OCA\OpenRegister\AppHost\Service\StoreDescriptor;
use OCA\OpenRegister\AppHost\Service\StoreListing;
use OCA\OpenRegister\AppHost\Service\StoreSharing;
use OCA\OpenRegister\AppHost\Store\StoreInstallChoice;
use OCA\OpenRegister\AppHost\Store\StoreManifest;
use PHPUnit\Framework\TestCase;

/**
 * The install plan keeps the store and the choice; a resolved item knows whether it is federated.
 *
 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
 */
class StoreInstallPlanTest extends TestCase {

	public function testThePlanKeepsTheStoreAndTheChoice(): void {
		$store  = StoreManifest::fromManifest(appId: 'larpinq', manifest: ['store' => ['schema' => 'skill-set']]);
		$choice = new StoreInstallChoice(slug: 'fantasy-skills', target: 'world-1');

		$plan = new StoreInstallPlan(store: $store, choice: $choice);

		$this->assertSame($store, $plan->store);
		$this->assertSame($choice, $plan->choice);
	}

	public function testAnItemResolvedThroughOfferedTypesIsFederated(): void {
		$resolved = new ResolvedStoreItem(descriptor: $this->descriptor(types: ['bundle']), item: ['slug' => 'a-set']);

		$this->assertTrue($resolved->isFederated());
		$this->assertSame(['slug' => 'a-set'], $resolved->item);
	}

	public function testAnItemResolvedWithoutOfferedTypesIsNotFederated(): void {
		$resolved = new ResolvedStoreItem(descriptor: $this->descriptor(types: []), item: []);

		$this->assertFalse($resolved->isFederated());
	}

	/**
	 * A descriptor offering the given types.
	 *
	 * @param array<int, string> $types The offered types.
	 *
	 * @return StoreDescriptor
	 */
	private function descriptor(array $types): StoreDescriptor {
		return new StoreDescriptor(
			listing: new StoreListing(appId: 'larpinq', schema: 'skill-set', defaultRegister: 'larpinq'),
			sharing: new StoreSharing(types: $types)
		);
	}
}
