<?php

/**
 * Tail tests for ConfigurationSeedService: entries without a value and domains with an empty default.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/settings-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationDraft;
use OCA\OpenRegister\Db\ConfigurationDraftSet;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSeedService;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationValueStore;
use OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * What the seed skips without staging.
 */
#[CoversClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSeedService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDraft::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationDraftSet::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesTrait(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\RegisterSeedActionProvidersEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderRegistry::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ConfigurationSeedServiceTailTest extends TestCase {

	/**
	 * Draft service answering one open set; every staged key is recorded.
	 *
	 * @param array<int, string> $staged The staged keys, filled by reference.
	 *
	 * @return ConfigurationDraftService
	 */
	private function drafts(array &$staged): ConfigurationDraftService {
		$set = new ConfigurationDraftSet();
		$set->setUuid('set-seed');
		$set->setName('seed');
		$set->setState(ConfigurationDraftSet::STATE_OPEN);
		$drafts = $this->createMock(ConfigurationDraftService::class);
		$drafts->method('openSet')->willReturn($set);
		$drafts->method('draftValue')->willReturnCallback(
			static function ($target) use (&$staged): ConfigurationDraft {
				$staged[] = $target->address->configKey;
				return new ConfigurationDraft();
			}
		);

		return $drafts;
	}//end drafts()

	/**
	 * A store where nothing is set yet.
	 *
	 * @return ConfigurationValueStore
	 */
	private function store(): ConfigurationValueStore {
		$store = $this->createMock(ConfigurationValueStore::class);
		$store->method('readAt')->willReturnCallback(
			static fn (ConfigurationAddress $address): ConfigurationSnapshot => ConfigurationSnapshot::absent(
				address: $address
			)
		);

		return $store;
	}//end store()

	/**
	 * A provider entry without a value, or that is not an entry, is skipped as invalid.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAValueIsSkipped(): void {
		$provider = new class () implements SeedActionProviderInterface {
			public function getId(): string {
				return 'dossiq';
			}

			public function getLabel(): string {
				return 'Dossiq';
			}

			public function seedEntries(): array {
				return [
					['layer' => ConfigurationLayer::INSTANCE, 'configKey' => 'dossiq.noValue'],
					['layer' => ConfigurationLayer::INSTANCE, 'configKey' => 'dossiq.ok', 'value' => 1],
				];
			}
		};
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (RegisterSeedActionProvidersEvent $event) use ($provider): void {
				$event->registerProvider($provider);
			}
		);
		$staged = [];

		$answer = (new ConfigurationSeedService($this->drafts($staged), $this->store(), $this->createMock(AppSettingsInterface::class), new SeedActionProviderRegistry($dispatcher)))
			->seedFrom(providerId: 'dossiq');

		$this->assertSame(['dossiq.ok'], $staged);
		$this->assertSame(['dossiq.noValue'], array_column($answer['skipped'], 'key'));
	}//end testAnEntryWithoutAValueIsSkipped()

	/**
	 * A domain whose default is empty is skipped as having no default.
	 *
	 * @return void
	 */
	public function testAnEmptyDefaultIsSkipped(): void {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getRbacSettingsOnly')->willReturn(['rbac' => [], 'availableGroups' => []]);
		$settings->method('getMultitenancySettingsOnly')->willReturn(['multitenancy' => ['enabled' => false]]);
		$settings->method('getOrganisationSettingsOnly')->willReturn(['organisation' => ['auto' => true]]);
		$settings->method('getRetentionSettingsOnly')->willReturn(['objectArchiveRetention' => 1]);
		$settings->method('getArchivalSettingsOnly')->willReturn(['notificationLeadDays' => 30]);
		$settings->method('getObjectSettingsOnly')->willReturn(['vectorizationEnabled' => false]);
		$settings->method('getFileSettingsOnly')->willReturn(['chunkingStrategy' => 'x']);
		$settings->method('getLLMSettingsOnly')->willReturn(['enabled' => false]);
		$staged = [];

		$answer = (new ConfigurationSeedService($this->drafts($staged), $this->store(), $settings))->seed();

		$this->assertNotContains('rbac', $staged);
		$this->assertSame(['rbac'], array_column($answer['skipped'], 'key'));
	}//end testAnEmptyDefaultIsSkipped()
	/**
	 * A reference is trimmed, a blank reference or key is invalid, and one staged default is named in the singular.
	 *
	 * @return void
	 */
	public function testAReferenceIsTrimmedAndABlankOneOrKeyIsSkipped(): void {
		$provider = new class () implements SeedActionProviderInterface {
			public function getId(): string {
				return 'dossiq';
			}

			public function getLabel(): string {
				return 'Dossiq';
			}

			public function seedEntries(): array {
				return [
					'not an entry',
					['layer' => ConfigurationLayer::INSTANCE, 'configKey' => '  ', 'value' => 1],
					['layer' => ConfigurationLayer::REGISTER, 'layerRef' => '   ', 'configKey' => 'dossiq.blankRef', 'value' => 1],
					['layer' => ConfigurationLayer::REGISTER, 'layerRef' => ' zaken ', 'configKey' => ' dossiq.trimmed ', 'value' => 2],
				];
			}
		};
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (RegisterSeedActionProvidersEvent $event) use ($provider): void {
				$event->registerProvider($provider);
			}
		);
		$staged = [];

		$answer = (new ConfigurationSeedService($this->drafts($staged), $this->store(), $this->createMock(AppSettingsInterface::class), new SeedActionProviderRegistry($dispatcher)))
			->seedFrom(providerId: 'dossiq', name: 'named');

		$this->assertSame(['dossiq.trimmed'], $staged);
		$this->assertSame([['key' => 'dossiq.trimmed', 'layer' => ConfigurationLayer::REGISTER, 'layerRef' => 'zaken', 'value' => 2]], $answer['seeded']);
		$this->assertSame(['', '  ', 'dossiq.blankRef'], array_column($answer['skipped'], 'key'));
		$this->assertSame('1 default staged as drafts. Review the set and deploy it to make them live.', $answer['message']);
	}//end testAReferenceIsTrimmedAndABlankOneOrKeyIsSkipped()
}//end class
