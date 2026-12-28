<?php

/**
 * OrganisationController: the identity, nested quota and parent helpers of the update path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\OrganisationController;
use OCA\OpenRegister\Db\Organisation;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The update helpers, called without the controller's services: none of them uses one.
 */
final class OrganisationControllerFieldHelpersTest extends TestCase {

	/**
	 * Invoke a private method on a controller built without its constructor.
	 *
	 * @param string              $method The method name.
	 * @param array<string,mixed> $args   Named arguments.
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$controller = (new ReflectionClass(OrganisationController::class))->newInstanceWithoutConstructor();
		return (new ReflectionMethod(OrganisationController::class, $method))->invokeArgs($controller, $args);
	}//end call()

	/**
	 * Identity fields: present keys are trimmed, blank or null clears, non-scalar and absent keys are left.
	 *
	 * @return void
	 */
	public function testIdentityFieldsAreTrimmedClearedOrSkipped(): void {
		$organisation = new Organisation();
		$organisation->setSummary('kept');
		$organisation->setOin('old');
		$organisation->setRsin('old');
		$organisation->setKvk('old');

		$this->call('applyIdentityFieldUpdates', [
			'organisation' => $organisation,
			'data' => ['tooi' => '  https://identifier.overheid.nl/tooi/id/gemeente/gm0363 ', 'oin' => '   ', 'rsin' => null, 'kvk' => ['x'], 'pki' => 123],
		]);

		$this->assertSame('kept', $organisation->getSummary());
		$this->assertSame('https://identifier.overheid.nl/tooi/id/gemeente/gm0363', $organisation->getTooi());
		$this->assertNull($organisation->getOin());
		$this->assertNull($organisation->getRsin());
		$this->assertSame('old', $organisation->getKvk());
		$this->assertSame('123', $organisation->getPki());
	}//end testIdentityFieldsAreTrimmedClearedOrSkipped()

	/**
	 * Nested quotas: a flat key wins, a non-numeric value is ignored, zero and null are unlimited.
	 *
	 * @return void
	 */
	public function testNestedQuotasRespectFlatKeysAndIgnoreJunk(): void {
		$organisation = new Organisation();
		$organisation->setStorageQuota(5);
		$organisation->setBandwidthQuota(5);
		$organisation->setRequestQuota(5);
		$organisation->setUserQuota(5);

		$this->call('applyNestedQuotaUpdates', [
			'organisation' => $organisation,
			'data' => [
				'storageQuota' => 99,
				'quota' => ['storage' => 1, 'bandwidth' => 'lots', 'requests' => 0, 'users' => null, 'objects' => '12', 'objectsSchema' => ' s-1 '],
			],
		]);

		$this->assertSame(5, $organisation->getStorageQuota());
		$this->assertSame(5, $organisation->getBandwidthQuota());
		$this->assertNull($organisation->getRequestQuota());
		$this->assertNull($organisation->getUserQuota());
		$this->assertSame(12, $organisation->getObjectQuota());
		$this->assertSame('s-1', $organisation->getObjectQuotaSchema());
	}//end testNestedQuotasRespectFlatKeysAndIgnoreJunk()

	/**
	 * The nested limits alone: they set only the quotas that have no flat key and a usable value, and leave the schema.
	 *
	 * @return void
	 */
	public function testNestedQuotaLimitsSkipFlatKeysAndLeaveTheSchema(): void {
		$organisation = new Organisation();
		$organisation->setStorageQuota(5);
		$organisation->setObjectQuotaSchema('old');

		$this->call('applyNestedQuotaLimits', [
			'organisation' => $organisation,
			'data' => ['storageQuota' => 99],
			'quota' => ['storage' => 1, 'bandwidth' => '7', 'objectsSchema' => 'new'],
		]);

		$this->assertSame(5, $organisation->getStorageQuota());
		$this->assertSame(7, $organisation->getBandwidthQuota());
		$this->assertSame('old', $organisation->getObjectQuotaSchema());
	}//end testNestedQuotaLimitsSkipFlatKeysAndLeaveTheSchema()

	/**
	 * The nested object-quota schema: blank clears, a non-string is ignored, a flat key wins.
	 *
	 * @return void
	 */
	public function testNestedQuotaSchemaBlankClearsAndJunkIsIgnored(): void {
		$organisation = new Organisation();
		$organisation->setObjectQuotaSchema('old');

		$this->call('applyNestedQuotaSchema', ['organisation' => $organisation, 'quota' => ['objectsSchema' => 7]]);
		$this->assertSame('old', $organisation->getObjectQuotaSchema());

		$this->call(
			'applyNestedQuotaUpdates',
			['organisation' => $organisation, 'data' => ['quota' => ['objectsSchema' => 'x'], 'objectQuotaSchema' => 'y']]
		);
		$this->assertSame('old', $organisation->getObjectQuotaSchema());

		$this->call('applyNestedQuotaSchema', ['organisation' => $organisation, 'quota' => ['objectsSchema' => '  ']]);
		$this->assertNull($organisation->getObjectQuotaSchema());
	}//end testNestedQuotaSchemaBlankClearsAndJunkIsIgnored()

	/**
	 * The value helpers.
	 *
	 * @return void
	 */
	public function testValueHelpers(): void {
		$this->assertNull($this->call('trimmedOrNull', ['value' => null]));
		$this->assertNull($this->call('trimmedOrNull', ['value' => " \t"]));
		$this->assertSame('a b', $this->call('trimmedOrNull', ['value' => ' a b ']));
		$this->assertTrue($this->call('isNullOrScalar', ['value' => null]));
		$this->assertTrue($this->call('isNullOrScalar', ['value' => false]));
		$this->assertFalse($this->call('isNullOrScalar', ['value' => []]));
		$this->assertTrue($this->call('hasQuotaValue', ['quota' => ['users' => null], 'key' => 'users']));
		$this->assertFalse($this->call('hasQuotaValue', ['quota' => [], 'key' => 'users']));
		$this->assertFalse($this->call('hasQuotaValue', ['quota' => ['users' => 'x'], 'key' => 'users']));
		$this->assertTrue($this->call('mayBeAssignedAsParent', ['newParent' => null]));
		$this->assertFalse($this->call('mayBeAssignedAsParent', ['newParent' => 42]));
	}//end testValueHelpers()
}//end class
