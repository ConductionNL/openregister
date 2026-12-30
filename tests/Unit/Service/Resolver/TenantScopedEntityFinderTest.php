<?php

/**
 * TenantScopedEntityFinder: the resolver's tenant rule for registers and schemas.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resolver
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Service\Resolver\TenantScopedEntityFinder;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Resolver\TenantScopedEntityFinder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConfigLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterSchemaMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\UnresolvedValueException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
final class TenantScopedEntityFinderTest extends TestCase {

	/**
	 * The register mapper.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registers;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemas;

	/**
	 * The finder under test.
	 *
	 * @var TenantScopedEntityFinder
	 */
	private TenantScopedEntityFinder $finder;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapper::class);
		$this->schemas   = $this->createMock(SchemaMapper::class);
		$this->finder    = new TenantScopedEntityFinder(mappers: new RegisterSchemaMappers($this->registers, $this->schemas));
	}//end setUp()

	private static function register(?string $organisation = null): Register {
		$register = new Register();
		$register->setId(5);
		$register->setSlug('cases');
		$register->setSchemas([36, 37]);
		if ($organisation !== null) {
			$register->setOrganisation($organisation);
		}

		return $register;
	}//end register()

	private static function schema(int $id, ?string $organisation = null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('case');
		if ($organisation !== null) {
			$schema->setOrganisation($organisation);
		}

		return $schema;
	}//end schema()

	private static function lookup(?string $organisation = null): ConfigLookup {
		return new ConfigLookup('zaken', 'case_register', null, $organisation);
	}//end lookup()

	public function testWithoutAnExplicitTenantTheRegisterComesFromTheTenantFilteredMapper(): void {
		$register = self::register('org-other');
		$this->registers->expects($this->once())->method('find')->with('cases')->willReturn($register);

		$this->assertSame($register, $this->finder->register(lookup: self::lookup(), slugOrUuid: 'cases'));
	}//end testWithoutAnExplicitTenantTheRegisterComesFromTheTenantFilteredMapper()

	public function testWithAnExplicitTenantTheRegisterIsReadUnfilteredAndKeptWhenItIsThatTenants(): void {
		$register = self::register('org-a');
		$this->registers->expects($this->once())->method('find')->with('cases', true, false)->willReturn($register);

		$this->assertSame($register, $this->finder->register(lookup: self::lookup('org-a'), slugOrUuid: 'cases'));
	}//end testWithAnExplicitTenantTheRegisterIsReadUnfilteredAndKeptWhenItIsThatTenants()

	public function testWithAnExplicitTenantARegisterWithoutOrganisationIsKept(): void {
		$register = self::register();
		$this->registers->method('find')->willReturn($register);

		$this->assertSame($register, $this->finder->register(lookup: self::lookup('org-a'), slugOrUuid: 'cases'));
	}//end testWithAnExplicitTenantARegisterWithoutOrganisationIsKept()

	public function testWithAnExplicitTenantAnotherTenantsRegisterIsNotFound(): void {
		$this->registers->method('find')->willReturn(self::register('org-other'));

		try {
			$this->finder->register(lookup: self::lookup('org-a'), slugOrUuid: 'cases');
			$this->fail('A register of another organisation must not be returned.');
		} catch (RegisterNotFoundException $e) {
			$this->assertNull($e->getPrevious());
		}
	}//end testWithAnExplicitTenantAnotherTenantsRegisterIsNotFound()

	public function testAMissingOrAmbiguousRegisterIsNotFoundWithTheCauseKept(): void {
		$missing = new DoesNotExistException('none');
		$this->registers->method('find')->willThrowException($missing);

		try {
			$this->finder->register(lookup: self::lookup(), slugOrUuid: 'cases');
			$this->fail('A missing register must be refused.');
		} catch (RegisterNotFoundException $e) {
			$this->assertSame($missing, $e->getPrevious());
		}
	}//end testAMissingOrAmbiguousRegisterIsNotFoundWithTheCauseKept()

	public function testAnotherTenantsSchemaIsNotFoundAndItsOwnIsKept(): void {
		$own = self::schema(36, 'org-a');
		$this->schemas->method('find')->willReturnOnConsecutiveCalls(self::schema(36, 'org-other'), $own);

		try {
			$this->finder->schema(lookup: self::lookup('org-a'), slugOrUuid: 'case');
			$this->fail('A schema of another organisation must not be returned.');
		} catch (SchemaNotFoundException $e) {
			$this->assertNull($e->getPrevious());
		}

		$this->assertSame($own, $this->finder->schema(lookup: self::lookup('org-a'), slugOrUuid: 'case'));
	}//end testAnotherTenantsSchemaIsNotFoundAndItsOwnIsKept()

	public function testAnAmbiguousSchemaIsNotFoundWithTheCauseKept(): void {
		$ambiguous = new MultipleObjectsReturnedException('two');
		$this->schemas->expects($this->once())->method('find')->with('case')->willThrowException($ambiguous);

		try {
			$this->finder->schema(lookup: self::lookup(), slugOrUuid: 'case');
			$this->fail('An ambiguous schema must be refused.');
		} catch (SchemaNotFoundException $e) {
			$this->assertSame($ambiguous, $e->getPrevious());
		}
	}//end testAnAmbiguousSchemaIsNotFoundWithTheCauseKept()

	public function testARegisterAdmittingNoSuchSchemaGivesNull(): void {
		$this->schemas->method('findBySlugInIds')->willReturn(null);
		$this->schemas->expects($this->never())->method('find');

		$this->assertNull($this->finder->schemaInRegister(lookup: self::lookup(), slugOrUuid: 'case', register: self::register()));
	}//end testARegisterAdmittingNoSuchSchemaGivesNull()

	public function testWithoutAnExplicitTenantTheAdmittedSchemaIsReReadThroughTheTenantFilter(): void {
		$visible = self::schema(36);
		$this->schemas->method('findBySlugInIds')->with('case', [36, 37])->willReturn(self::schema(36));
		$this->schemas->expects($this->once())->method('find')->with(36)->willReturn($visible);

		$this->assertSame($visible, $this->finder->schemaInRegister(lookup: self::lookup(), slugOrUuid: 'case', register: self::register()));
	}//end testWithoutAnExplicitTenantTheAdmittedSchemaIsReReadThroughTheTenantFilter()

	public function testWithoutAnExplicitTenantAnAdmittedSchemaTheCallerCannotSeeGivesNull(): void {
		$this->schemas->method('findBySlugInIds')->willReturn(self::schema(36));
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('not in this tenant'));

		$this->assertNull($this->finder->schemaInRegister(lookup: self::lookup(), slugOrUuid: 'case', register: self::register()));
	}//end testWithoutAnExplicitTenantAnAdmittedSchemaTheCallerCannotSeeGivesNull()

	public function testWithAnExplicitTenantTheAdmittedSchemaIsKeptOnlyWhenItIsNotAnotherTenants(): void {
		$own = self::schema(36, 'org-a');
		$this->schemas->method('findBySlugInIds')->willReturnOnConsecutiveCalls(self::schema(36, 'org-other'), $own);
		$this->schemas->expects($this->never())->method('find');

		$this->assertNull($this->finder->schemaInRegister(lookup: self::lookup('org-a'), slugOrUuid: 'case', register: self::register()));
		$this->assertSame($own, $this->finder->schemaInRegister(lookup: self::lookup('org-a'), slugOrUuid: 'case', register: self::register()));
	}//end testWithAnExplicitTenantTheAdmittedSchemaIsKeptOnlyWhenItIsNotAnotherTenants()
}//end class
