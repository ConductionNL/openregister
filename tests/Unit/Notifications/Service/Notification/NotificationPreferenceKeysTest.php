<?php

/**
 * Unit tests for NotificationPreferenceKeys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationPreferenceKeys;
use PHPUnit\Framework\TestCase;

/**
 * A user override and a group default each have their own key, and every key fits the 64-character column.
 */
class NotificationPreferenceKeysTest extends TestCase {

	/**
	 * A global user override keeps the key it had before scopes existed.
	 *
	 * @return void
	 */
	public function testAGlobalUserOverrideKeepsItsOriginalKey(): void {
		$keys = new NotificationPreferenceKeys();

		$this->assertSame('notification_pref/zaak/termijn', $keys->userKeyFor(address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn')));
		$this->assertSame($keys->configKey(schemaSlug: 'zaak', notificationKey: 'termijn'), $keys->userKeyFor(address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn')));
	}//end testAGlobalUserOverrideKeepsItsOriginalKey()

	/**
	 * A scoped user override is stored under the scoped key.
	 *
	 * @return void
	 */
	public function testAScopedUserOverrideUsesTheScopedKey(): void {
		$address = new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'register:1');

		$this->assertSame('notif_pref_s/register:1/zaak/termijn', (new NotificationPreferenceKeys())->userKeyFor(address: $address));
	}//end testAScopedUserOverrideUsesTheScopedKey()

	/**
	 * A group default carries the group id, scoped or global.
	 *
	 * @return void
	 */
	public function testAGroupDefaultCarriesTheGroup(): void {
		$keys = new NotificationPreferenceKeys();

		$this->assertSame('notif_grp_pref/staff/schema:2/zaak/termijn', $keys->groupKeyFor(groupId: 'staff', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn', scope: 'schema:2')));
		$this->assertStringStartsWith('notif_grp_pref/staff/', $keys->groupKeyFor(groupId: 'staff', address: new PreferenceAddress(schemaSlug: 'zaak', notificationKey: 'termijn')));
	}//end testAGroupDefaultCarriesTheGroup()

	/**
	 * A key that would overflow the column is compressed, stably and without collisions.
	 *
	 * @return void
	 */
	public function testALongKeyIsCompressedStably(): void {
		$keys = new NotificationPreferenceKeys();
		$long = str_repeat('s', 60);

		$first = $keys->configKey(schemaSlug: $long, notificationKey: 'assigned');
		$this->assertSame(64, strlen($first));
		$this->assertSame($first, $keys->configKey(schemaSlug: $long, notificationKey: 'assigned'));
		$this->assertNotSame($first, $keys->configKey(schemaSlug: $long, notificationKey: 'assigned-to-you'));
	}//end testALongKeyIsCompressedStably()
}//end class
