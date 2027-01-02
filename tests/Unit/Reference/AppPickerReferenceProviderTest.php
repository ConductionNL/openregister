<?php

/**
 * Unit tests for AppPickerReferenceProvider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Reference
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Reference;

use OCA\OpenRegister\Reference\AppPickerReferenceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins what an app's Smart Picker entry says, and that it resolves no links itself.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
#[CoversClass(AppPickerReferenceProvider::class)]
final class AppPickerReferenceProviderTest extends TestCase {

	/**
	 * The entry carries the app's id, name and icon, comes after the generic entry, and names the app's own search provider.
	 *
	 * @return void
	 */
	public function testTheEntryIsTheApps(): void {
		$provider = new AppPickerReferenceProvider(appId: 'pipelinq', title: 'Pipelinq', iconUrl: '/apps/pipelinq/img/app.svg');

		$this->assertSame('openregister-ref-app-pipelinq', $provider->getId());
		$this->assertSame('Pipelinq', $provider->getTitle());
		$this->assertSame('/apps/pipelinq/img/app.svg', $provider->getIconUrl());
		$this->assertSame(['openregister_objects_app_pipelinq'], $provider->getSupportedSearchProviderIds());
		$this->assertGreaterThan(10, $provider->getOrder());
		$this->assertSame('openregister-ref-app-pipelinq', $provider->jsonSerialize()['id']);
	}//end testTheEntryIsTheApps()

	/**
	 * The entry resolves no links itself: app routes stay with the object provider and its single cache prefix.
	 *
	 * @return void
	 */
	public function testTheEntryResolvesNothing(): void {
		$provider = new AppPickerReferenceProvider(appId: 'pipelinq', title: 'Pipelinq', iconUrl: '');
		$link     = 'https://cloud.example.nl/apps/pipelinq/leads/0b7e3c1a-2f4d-4c5e-9a6b-7c8d9e0f1a2b';

		$this->assertFalse($provider->matchReference(referenceText: $link));
		$this->assertNull($provider->resolveReference(referenceText: $link));
		$this->assertNull($provider->getCacheKey(referenceId: $link));
	}//end testTheEntryResolvesNothing()
}//end class
