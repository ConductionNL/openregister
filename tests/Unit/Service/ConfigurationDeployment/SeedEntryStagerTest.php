<?php

/**
 * Unit tests for drafting seed entries into a set.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/settings-management/spec.md#requirement-the-settings-facade-writes-drafts-and-seeds-defaults-from-an-administered-action-req-cad-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ConfigurationDraft;
use OCA\OpenRegister\Db\ConfigurationDraftSet;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedEntryStager;
use PHPUnit\Framework\TestCase;

final class SeedEntryStagerTest extends TestCase {
	/** @var list<string> */
	private array $drafted = [];

	private function stager(): SeedEntryStager {
		$drafts = $this->createMock(ConfigurationDraftService::class);
		$drafts->method('draftValue')->willReturnCallback(
			function ($target): ConfigurationDraft {
				$address         = $target->address;
				$this->drafted[] = $target->setUuid . ':' . $address->layer . ':' . (string) $address->layerRef . ':' . $address->configKey;
				return new ConfigurationDraft();
			}
		);
		$store = $this->createMock(ConfigurationValueStore::class);
		$store->method('read')->willReturnCallback(
			static fn (string $layer, ?string $ref, string $key): ConfigurationSnapshot => ConfigurationSnapshot::absent(
				address: new ConfigurationAddress(layer: $layer, layerRef: $ref, configKey: $key)
			)
		);

		return new SeedEntryStager($drafts, $store);
	}//end stager()

	private function set(): ConfigurationDraftSet {
		$set = new ConfigurationDraftSet();
		$set->setUuid('set-1');

		return $set;
	}//end set()

	public function testTheInstanceTargetAddressesTheInstanceLayerOfTheSet(): void {
		$target = $this->stager()->instanceTarget($this->set(), 'rbac');

		$this->assertSame('set-1', $target->setUuid);
		$this->assertSame(ConfigurationLayer::INSTANCE, $target->address->layer);
		$this->assertNull($target->address->layerRef);
		$this->assertSame('rbac', $target->address->configKey);
	}//end testTheInstanceTargetAddressesTheInstanceLayerOfTheSet()

	public function testAReferencedEntryIsDraftedTrimmed(): void {
		$outcome = $this->stager()->stage(
			$this->set(),
			['layer' => ConfigurationLayer::REGISTER, 'layerRef' => ' zaken ', 'configKey' => ' k ', 'value' => 2]
		);

		$seeded = ['key' => 'k', 'layer' => ConfigurationLayer::REGISTER, 'layerRef' => 'zaken', 'value' => 2];
		$this->assertSame([SeedEntryStager::SEEDED, $seeded], $outcome);
		$this->assertSame(['set-1:register:zaken:k'], $this->drafted);
	}//end testAReferencedEntryIsDraftedTrimmed()

	public function testInvalidEntriesAreSkippedAndNothingIsDrafted(): void {
		$stager = $this->stager();
		foreach ([
			'not an entry',
			['layer' => ConfigurationLayer::INSTANCE, 'configKey' => 'k'],
			['layer' => 'nowhere', 'configKey' => 'k', 'value' => 1],
			['layer' => ConfigurationLayer::INSTANCE, 'configKey' => '  ', 'value' => 1],
			['layer' => ConfigurationLayer::REGISTER, 'layerRef' => 7, 'configKey' => 'k', 'value' => 1],
			['layer' => ConfigurationLayer::REGISTER, 'layerRef' => ' ', 'configKey' => 'k', 'value' => 1],
		] as $entry) {
			$this->assertSame(SeedEntryStager::SKIPPED, $stager->stage($this->set(), $entry)[0]);
		}

		$this->assertSame([], $this->drafted);
	}//end testInvalidEntriesAreSkippedAndNothingIsDrafted()

	public function testAnInstanceEntryIsDraftedWithoutAReference(): void {
		$outcome = $this->stager()->stage($this->set(), ['layer' => ConfigurationLayer::INSTANCE, 'configKey' => 'k', 'value' => ['a' => 1]]);

		$this->assertSame(SeedEntryStager::SEEDED, $outcome[0]);
		$this->assertSame(['set-1:instance::k'], $this->drafted);
	}//end testAnInstanceEntryIsDraftedWithoutAReference()
}//end class
