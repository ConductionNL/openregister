<?php

/**
 * Tail tests for ShareableConfigCatalogue: an install with a target stamp.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Kernel\Contracts\Value\BundleObjectStamp;
use OCA\OpenRegister\Service\Config\FederatedConfigServiceInterface;
use OCA\OpenRegister\Service\Config\ShareableConfigCatalogue;
use OCA\OpenRegister\Service\Config\ShareableConfigTypeRegistryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The stamp reaches the install as its prepare step, and that step stamps the bundle.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ShareableConfigCatalogue::class)]
#[UsesClass(BundleObjectStamp::class)]
final class ShareableConfigCatalogueTailTest extends TestCase {

	/**
	 * The prepare callable handed to the install stamps the matching objects.
	 *
	 * @return void
	 */
	public function testAStampIsHandedOnAsThePrepareStep(): void {
		$prepared = null;
		$federated = $this->createMock(FederatedConfigServiceInterface::class);
		$federated->expects($this->once())->method('install')->willReturnCallback(
			static function (string $typeId, array $bundle, string $source, ?callable $prepare) use (&$prepared): array {
				$prepared = $prepare === null ? null : $prepare($bundle);
				return ['installed' => true];
			}
		);
		$catalogue = new ShareableConfigCatalogue($this->createMock(ShareableConfigTypeRegistryInterface::class), $federated);
		$bundle = ['objects' => [['@self' => ['schema' => 'zaak'], 'title' => 'A'], ['@self' => ['schema' => 'other'], 'title' => 'B']]];

		$report = $catalogue->install('demo.type', $bundle, 'https://store.example', new BundleObjectStamp('tenant', ['zaak'], 'org-1'));

		$this->assertSame(['installed' => true], $report);
		$this->assertSame('org-1', $prepared['objects'][0]['tenant']);
		$this->assertArrayNotHasKey('tenant', $prepared['objects'][1]);
	}//end testAStampIsHandedOnAsThePrepareStep()
}//end class
