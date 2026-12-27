<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\RegisterResolverService;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCA\OpenRegister\Service\Resolver\ActiveTenantWatch;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * RegisterResolverService::clearCache called directly: a register and a schema looked up
 * twice are read once, and read again after the cache is cleared.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class RegisterResolverClearCacheDirectTest extends TestCase {

	public function testClearCacheMakesTheNextLookupReadAgain(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('the-slug');
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->exactly(2))->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->exactly(2))->method('find')->willReturn(new Schema());

		$resolver = new RegisterResolverService(
			appConfig: $appConfig,
			mappers: new RegisterSchemaMappers($registers, $schemas),
			tenantWatch: new ActiveTenantWatch(organisationService: $this->createMock(OrganisationService::class), logger: new NullLogger())
		);
		$register = new ConfigLookup('app', 'x_register');
		$schema = new ConfigLookup('app', 'x_schema');

		$resolver->lookupRegister($register);
		$resolver->lookupRegister($register);
		$resolver->lookupSchema($schema);
		$resolver->lookupSchema($schema);

		$resolver->clearCache();

		$resolver->lookupRegister($register);
		$resolver->lookupSchema($schema);
	}//end testClearCacheMakesTheNextLookupReadAgain()
}//end class
