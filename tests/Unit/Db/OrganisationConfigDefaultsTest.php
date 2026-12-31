<?php

/**
 * OrganisationConfigDefaultsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationConfigDefaults;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests the organisation config reads moved out of OrganisationMapper.
 */
class OrganisationConfigDefaultsTest extends TestCase {

	/**
	 * A reads helper over an app config holding the given openregister values.
	 *
	 * @param array<string, string> $values Config key => value.
	 *
	 * @return OrganisationConfigDefaults
	 */
	private function defaults(array $values): OrganisationConfigDefaults {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($values[$key] ?? $default)
		);

		return new OrganisationConfigDefaults(appConfig: $appConfig);
	}//end defaults()

	/**
	 * The newer defaultOrganisation key wins over the legacy JSON.
	 *
	 * @return void
	 */
	public function testDirectKeyWinsOverLegacyJson(): void {
		$defaults = $this->defaults([
			'defaultOrganisation' => 'uuid-new',
			'organisation'        => '{"default_organisation":"uuid-old"}',
		]);

		$this->assertSame('uuid-new', $defaults->defaultOrganisation());
	}//end testDirectKeyWinsOverLegacyJson()

	/**
	 * Without the direct key the legacy JSON answers; without either, null.
	 *
	 * @return void
	 */
	public function testLegacyJsonThenNull(): void {
		$this->assertSame('uuid-old', $this->defaults(['organisation' => '{"default_organisation":"uuid-old"}'])->defaultOrganisation());
		$this->assertNull($this->defaults(['organisation' => '{"other":1}'])->defaultOrganisation());
		$this->assertNull($this->defaults(['organisation' => 'not json'])->defaultOrganisation());
		$this->assertNull($this->defaults([])->defaultOrganisation());
	}//end testLegacyJsonThenNull()

	/**
	 * Entity RBAC is enforced only when the switch reads exactly "enabled".
	 *
	 * @return void
	 */
	public function testEntityRbacEnforcedOnlyWhenEnabled(): void {
		$this->assertTrue($this->defaults(['rbac_entity_enforcement' => 'enabled'])->entityRbacEnforced());
		$this->assertFalse($this->defaults(['rbac_entity_enforcement' => 'disabled'])->entityRbacEnforced());
		$this->assertFalse($this->defaults([])->entityRbacEnforced());
	}//end testEntityRbacEnforcedOnlyWhenEnabled()
}//end class
