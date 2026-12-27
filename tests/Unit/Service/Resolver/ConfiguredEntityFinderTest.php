<?php

/**
 * Tests for the tenant-aware fetch of configured registers, schemas and properties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCA\OpenRegister\Service\Resolver\ConfiguredEntityFinder;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Without an explicit organisation the mapper scopes the fetch; with one, the
 * finder refuses an entity of another organisation itself.
 */
final class ConfiguredEntityFinderTest extends TestCase {

	private RegisterMapper&MockObject $registers;

	private SchemaMapper&MockObject $schemas;

	private ConfiguredEntityFinder $finder;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->schemas   = $this->createMock(SchemaMapper::class);
		$this->finder    = new ConfiguredEntityFinder(mappers: new RegisterSchemaMappers($this->registers, $this->schemas));
	}//end setUp()

	/**
	 * Without an explicit organisation the mapper's own tenant filter applies.
	 *
	 * @return void
	 */
	public function testRegisterInCallerTenantUsesTheMapperFilter(): void {
		$register = new Register();
		$this->registers->expects($this->once())->method('find')->with('cases')->willReturn($register);

		$this->assertSame($register, $this->finder->findRegister(lookup: new ConfigLookup('app', 'x_register'), slugOrUuid: 'cases'));
	}//end testRegisterInCallerTenantUsesTheMapperFilter()

	/**
	 * With an explicit organisation the filter is bypassed and a foreign register refused.
	 *
	 * @return void
	 */
	public function testRegisterOfAnotherOrganisationIsNotFound(): void {
		$register = new Register();
		$register->setOrganisation('org-b');
		$this->registers->expects($this->once())->method('find')->with('cases', true, false)->willReturn($register);

		$this->expectException(RegisterNotFoundException::class);
		$this->finder->findRegister(lookup: new ConfigLookup('app', 'x_register', null, 'org-a'), slugOrUuid: 'cases');
	}//end testRegisterOfAnotherOrganisationIsNotFound()

	/**
	 * A register of the requested organisation, or of none, is returned.
	 *
	 * @return void
	 */
	public function testRegisterOfTheRequestedOrganisationIsReturned(): void {
		$register = new Register();
		$register->setOrganisation('org-a');
		$this->registers->method('find')->willReturn($register);

		$this->assertSame($register, $this->finder->findRegister(lookup: new ConfigLookup('app', 'x_register', null, 'org-a'), slugOrUuid: 'cases'));
	}//end testRegisterOfTheRequestedOrganisationIsReturned()

	/**
	 * A missing or ambiguous register becomes the resolver's not-found failure, keeping the cause.
	 *
	 * @return void
	 */
	public function testMissingRegisterKeepsTheCause(): void {
		$cause = new MultipleObjectsReturnedException('two');
		$this->registers->method('find')->willThrowException($cause);

		try {
			$this->finder->findRegister(lookup: new ConfigLookup('app', 'x_register'), slugOrUuid: 'cases');
			$this->fail('Expected RegisterNotFoundException');
		} catch (RegisterNotFoundException $e) {
			$this->assertSame($cause, $e->getPrevious());
			$this->assertSame('cases', $e->getResolvedValue());
		}
	}//end testMissingRegisterKeepsTheCause()

	/**
	 * A schema follows the same tenancy rule as a register.
	 *
	 * @return void
	 */
	public function testSchemaOfAnotherOrganisationIsNotFound(): void {
		$schema = new Schema();
		$schema->setOrganisation('org-b');
		$this->schemas->method('find')->willReturn($schema);

		$this->expectException(SchemaNotFoundException::class);
		$this->finder->findSchema(lookup: new ConfigLookup('app', 'x_schema', null, 'org-a'), slugOrUuid: 'person');
	}//end testSchemaOfAnotherOrganisationIsNotFound()

	/**
	 * A missing schema becomes the resolver's not-found failure.
	 *
	 * @return void
	 */
	public function testMissingSchemaIsNotFound(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('none'));

		$this->expectException(SchemaNotFoundException::class);
		$this->finder->findSchema(lookup: new ConfigLookup('app', 'x_schema'), slugOrUuid: 'person');
	}//end testMissingSchemaIsNotFound()

	/**
	 * A slug the register does not carry falls back to the global schema lookup.
	 *
	 * @return void
	 */
	public function testSchemaOutsideTheRegisterFallsBackToTheGlobalLookup(): void {
		$register = new Register();
		$register->setSchemas([]);
		$schema = new Schema();
		$this->schemas->method('find')->willReturn($schema);

		$found = $this->finder->findSchemaInRegister(lookup: new ConfigLookup('app', 'x_schema'), slugOrUuid: 'person', register: $register);
		$this->assertSame($schema, $found);
	}//end testSchemaOutsideTheRegisterFallsBackToTheGlobalLookup()

	/**
	 * A property is found by its key, then by its slug, name or id.
	 *
	 * @return void
	 */
	public function testPropertyByKeyThenByIdentifier(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string'], 'k2' => ['type' => 'number', 'slug' => 'amount'], 'bare' => 'x']);
		$lookup = new ConfigLookup('app', 'x_property');

		$this->assertSame(['title', ['type' => 'string']], $this->finder->findProperty(schema: $schema, lookup: $lookup, propertyId: 'title'));
		$this->assertSame(['k2', ['type' => 'number', 'slug' => 'amount']], $this->finder->findProperty(schema: $schema, lookup: $lookup, propertyId: 'amount'));
	}//end testPropertyByKeyThenByIdentifier()

	/**
	 * An unknown property names the schema and the configured value.
	 *
	 * @return void
	 */
	public function testUnknownPropertyNamesTheSchema(): void {
		$schema = new Schema();
		$schema->setSlug('person');
		$schema->setProperties(['title' => ['type' => 'string'], 'bare' => 'x']);

		try {
			$this->finder->findProperty(schema: $schema, lookup: new ConfigLookup('app', 'x_property'), propertyId: 'bare');
			$this->fail('Expected PropertyNotFoundException');
		} catch (PropertyNotFoundException $e) {
			$this->assertSame('person', $e->getSchemaIdentifier());
			$this->assertSame('bare', $e->getResolvedValue());
			$this->assertSame('x_property', $e->getConfigKey());
		}
	}//end testUnknownPropertyNamesTheSchema()
}//end class
