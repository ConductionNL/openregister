<?php

/**
 * Unit tests for OrganisationJson.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db\Organisation;

use DateTime;
use OCA\OpenRegister\Db\Organisation\OrganisationJson;
use PHPUnit\Framework\TestCase;

/**
 * The JSON form of an organisation is built from its field values, in a fixed key order.
 */
class OrganisationJsonTest extends TestCase {

	/**
	 * Every field an organisation serialises, with the derived ones it computes.
	 *
	 * @return array<string, mixed>
	 */
	private function fields(): array {
		$names = ['id', 'uuid', 'slug', 'name', 'description', 'owner', 'parent', 'children', 'storageQuota', 'bandwidthQuota',
			'requestQuota', 'userQuota', 'objectQuota', 'objectQuotaSchema', 'status', 'environment', 'type', 'isLocalTenant',
			'remoteInstanceUrl', 'contactEmail', 'defaultPermissionLevel', 'qualityScore', 'qualityStatus', 'summary', 'oin', 'tooi',
			'rsin', 'kvk', 'legalName', 'pki', 'image', 'registrationStatus', 'mergedInto', 'mergedAt', 'provisionedAt', 'suspendedAt',
			'deprovisionedAt', 'retainedAt', 'mail', 'contacts', 'notes', 'todos', 'calendar', 'talk', 'deck'];

		return array_merge(
			array_fill_keys($names, null),
			[
				'userIds' => ['alice', 'bob'],
				'memberGroups' => ['staff'],
				'isActive' => true,
				'authorization' => ['register' => ['read' => []]],
				'createdFormatted' => '2026-12-01T10:00:00+00:00',
				'updatedFormatted' => null,
			]
		);
	}//end fields()

	/**
	 * The members are listed and counted, and the defaults stand in for unset tenancy values.
	 *
	 * @return void
	 */
	public function testMembersAreListedAndCountedAndTenancyDefaultsApply(): void {
		$json = (new OrganisationJson())->serialise(fields: $this->fields());

		$this->assertSame(['alice', 'bob'], $json['users']);
		$this->assertSame(['staff'], $json['groups']);
		$this->assertSame(2, $json['usage']['users']);
		$this->assertSame(1, $json['usage']['groups']);
		$this->assertNull($json['usage']['storage']);
		$this->assertTrue($json['active']);
		$this->assertSame([], $json['children']);
		$this->assertSame('active', $json['status']);
		$this->assertSame('production', $json['environment']);
		$this->assertSame('organisation', $json['type']);
		$this->assertTrue($json['isLocalTenant']);
		$this->assertSame(['register' => ['read' => []]], $json['authorization']);
		$this->assertNull($json['quota']['groups']);
	}//end testMembersAreListedAndCountedAndTenancyDefaultsApply()

	/**
	 * Lifecycle dates come out as ISO 8601, and the workspace links under an underscore.
	 *
	 * @return void
	 */
	public function testDatesAreIsoAndWorkspaceLinksAreUnderscored(): void {
		$fields = $this->fields();
		$fields['mergedAt'] = new DateTime('2026-12-02T08:30:00+00:00');
		$fields['deck'] = ['board' => 7];
		$fields['storageQuota'] = 1024;

		$json = (new OrganisationJson())->serialise(fields: $fields);

		$this->assertSame('2026-12-02T08:30:00+00:00', $json['mergedAt']);
		$this->assertNull($json['retainedAt']);
		$this->assertSame('2026-12-01T10:00:00+00:00', $json['created']);
		$this->assertSame(['board' => 7], $json['_deck']);
		$this->assertSame(1024, $json['quota']['storage']);
	}//end testDatesAreIsoAndWorkspaceLinksAreUnderscored()

	/**
	 * The keys come in the order the API has always answered them.
	 *
	 * @return void
	 */
	public function testKeysComeInTheirFixedOrder(): void {
		$keys = array_keys((new OrganisationJson())->serialise(fields: $this->fields()));

		$this->assertSame(['id', 'uuid', 'slug', 'name', 'description', 'users', 'groups', 'owner', 'active', 'parent', 'children', 'quota', 'usage', 'authorization'], array_slice($keys, 0, 14));
		$this->assertSame(['_mail', '_contacts', '_notes', '_todos', '_calendar', '_talk', '_deck'], array_slice($keys, -7));
	}//end testKeysComeInTheirFixedOrder()
}//end class
