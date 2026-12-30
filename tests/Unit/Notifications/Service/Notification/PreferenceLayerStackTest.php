<?php

/**
 * Unit tests for PreferenceLayerStack.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceLayerStack;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceLookup;
use PHPUnit\Framework\TestCase;

/**
 * The group default and the user's own value stack over the schema default,
 * a scoped value beats the same party's global one, and every layer that
 * decided is recorded.
 */
class PreferenceLayerStackTest extends TestCase {
	private const BASE = ['enabled' => true, 'channels' => ['email', 'nc'], 'source' => 'schema-default', 'scope' => 'global'];

	/**
	 * A store answering from two maps keyed by party and scope.
	 *
	 * @param array<string, array<string, mixed>> $overrides User values by "uid|scope".
	 * @param array<string, array<string, mixed>> $groupDefaults Group values by "gid|scope".
	 */
	private function store(array $overrides = [], array $groupDefaults = []): NotificationPreferencesInterface {
		$store = $this->createMock(originalClassName: NotificationPreferencesInterface::class);
		$store->method('overrideAt')->willReturnCallback(
			fn (string $userId, PreferenceAddress $address): ?array => $overrides[$userId . '|' . ($address->scope ?? 'global')] ?? null
		);
		$store->method('groupDefaultAt')->willReturnCallback(
			fn (string $groupId, PreferenceAddress $address): ?array => $groupDefaults[$groupId . '|' . ($address->scope ?? 'global')] ?? null
		);

		return $store;
	}

	private function lookup(array $scopes = []): PreferenceLookup {
		return new PreferenceLookup(schemaSlug: 'meldingen', notificationKey: 'created', scopes: $scopes, allowedChannels: ['email', 'nc']);
	}

	public function testNoStoredValueKeepsTheSchemaDefault(): void {
		$result = (new PreferenceLayerStack(store: $this->store(), reader: ['userId' => 'anna', 'groupIds' => ['team']]))->stack(lookup: $this->lookup(), base: self::BASE);

		$this->assertTrue(condition: $result['enabled']);
		$this->assertSame(expected: 'schema-default', actual: $result['source']);
		$this->assertSame(expected: [['layer' => 'schema-default', 'scope' => 'global', 'enabled' => true, 'channels' => ['email', 'nc']]], actual: $result['layers']);
	}

	public function testTheUserValueWinsOverTheGroupDefault(): void {
		$store = $this->store(overrides: ['anna|global' => ['enabled' => true]], groupDefaults: ['team|global' => ['enabled' => false, 'channels' => ['email']]]);

		$result = (new PreferenceLayerStack(store: $store, reader: ['userId' => 'anna', 'groupIds' => ['team']]))->stack(lookup: $this->lookup(), base: self::BASE);

		$this->assertTrue(condition: $result['enabled']);
		$this->assertSame(expected: ['email'], actual: $result['channels']);
		$this->assertSame(expected: 'user-override', actual: $result['source']);
		$this->assertSame(expected: ['schema-default', 'group-default', 'user-override'], actual: array_column($result['layers'], 'layer'));
		$this->assertSame(expected: 'team', actual: $result['layers'][1]['group']);
	}

	public function testAScopedValueBeatsTheSamePartysGlobalOne(): void {
		$store = $this->store(overrides: ['anna|global' => ['enabled' => true], 'anna|vergunningen' => ['enabled' => false]]);

		$result = (new PreferenceLayerStack(store: $store, reader: ['userId' => 'anna', 'groupIds' => []]))->stack(lookup: $this->lookup(scopes: ['vergunningen']), base: self::BASE);

		$this->assertFalse(condition: $result['enabled']);
		$this->assertSame(expected: 'vergunningen', actual: $result['scope']);
	}

	public function testTheFirstGroupWithAValueDecides(): void {
		$store = $this->store(groupDefaults: ['second|global' => ['enabled' => false], 'third|global' => ['enabled' => true]]);

		$result = (new PreferenceLayerStack(store: $store, reader: ['userId' => 'anna', 'groupIds' => ['first', 'second', 'third']]))->stack(lookup: $this->lookup(), base: self::BASE);

		$this->assertFalse(condition: $result['enabled']);
		$this->assertSame(expected: 'group-default', actual: $result['source']);
		$this->assertSame(expected: 'second', actual: $result['layers'][1]['group']);
	}

	public function testAGroupScopedValueBeatsAnyGroupsGlobalValue(): void {
		$store = $this->store(groupDefaults: ['first|global' => ['enabled' => true], 'second|vergunningen' => ['enabled' => false]]);

		$result = (new PreferenceLayerStack(store: $store, reader: ['userId' => 'anna', 'groupIds' => ['first', 'second']]))->stack(lookup: $this->lookup(scopes: ['vergunningen']), base: self::BASE);

		$this->assertFalse(condition: $result['enabled']);
		$this->assertSame(expected: 'vergunningen', actual: $result['scope']);
		$this->assertSame(expected: 'second', actual: $result['layers'][1]['group']);
	}
}
