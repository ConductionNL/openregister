<?php

/**
 * An aggregation never shows the values of an explicit-reveal property: a
 * group-by bucket key is the value, a min or max is the value, a filter is an
 * oracle on it, and none of them records a reveal.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationRunner::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\MetricExpressionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationPresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class AggregationRunnerExplicitRevealTest extends TestCase {

	/**
	 * A person schema whose BSN is explicit-reveal and readable by staff.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('brp-person');
		$schema->setProperties(
			[
				'municipality' => ['type' => 'string'],
				'citizenServiceNumber' => [
					'type' => 'string',
					'authorization' => ['read' => [['group' => 'staff']], 'reveal' => 'explicit'],
				],
			]
		);
		$schema->setConfiguration(
			[
				'x-openregister-aggregations' => [
					'byBsn' => ['metric' => 'count', 'groupBy' => ['field' => 'citizenServiceNumber']],
					'perMunicipality' => ['metric' => 'count', 'groupBy' => ['field' => 'municipality']],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * A register carrying the schema.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('brp');
		$register->setSchemas([7]);

		return $register;
	}//end register()

	/**
	 * A runner for a reader who may read the schema AND the BSN property.
	 *
	 * @return AggregationRunner The runner.
	 */
	private function runner(): AggregationRunner {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturn(true);

		$propertyRbac = $this->createMock(PropertyRbacHandler::class);
		$propertyRbac->method('canReadProperty')->willReturn(true);

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('callerQualifiesForAction')->willReturn(true);
		$magicMapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $table, ListQuery $listing): array {
				$this->fail('the refused aggregation reached the data');
			}
		);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($this->register());
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($this->schema());
		$schemaMapper->method('findInIds')->willReturn($this->schema());

		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $magicMapper),
					db: $this->createMock(IDBConnection::class)
				),
				cache: $this->createMock(AggregationCache::class)
			),
			access: new AggregationAccess(
				permissionHandler: $permissions,
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				propertyRbac: $propertyRbac,
				explicitReveal: new ExplicitReveal()
			),
			caller: new AggregationCaller(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class),
				placeholders: new PlaceholderResolver($session)
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->createMock(TranslationHandler::class),
				languageService: $this->createMock(LanguageService::class)
			)
		);
	}//end runner()

	/**
	 * An ad-hoc group-by on the BSN is refused for a reader who may read it.
	 *
	 * @return void
	 */
	public function testAnAdhocGroupByOnItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'count', layout: new AggregationLayout(groupBy: ['field' => 'citizenServiceNumber']))
		);
	}//end testAnAdhocGroupByOnItIsRefused()

	/**
	 * A max over the BSN is the value, and is refused.
	 *
	 * @return void
	 */
	public function testAnAdhocMaxOverItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'max', field: 'citizenServiceNumber')
		);
	}//end testAnAdhocMaxOverItIsRefused()

	/**
	 * A filter on the BSN is an oracle, and is refused.
	 *
	 * @return void
	 */
	public function testAnAdhocFilterOnItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(
				metric: 'count',
				filter: ['citizenServiceNumber' => '123457609'],
				layout: new AggregationLayout(groupBy: ['field' => 'municipality'])
			)
		);
	}//end testAnAdhocFilterOnItIsRefused()

	/**
	 * A declared aggregation grouping on the BSN is refused.
	 *
	 * @return void
	 */
	public function testADeclaredGroupByOnItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->run(ref: new NamedAggregationRef(register: 'brp', schema: 'brp-person', name: 'byBsn'));
	}//end testADeclaredGroupByOnItIsRefused()

	/**
	 * A caller narrowing a declared aggregation by the BSN is refused.
	 *
	 * @return void
	 */
	public function testANarrowingFilterOnItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->run(
			ref: new NamedAggregationRef(register: 'brp', schema: 'brp-person', name: 'perMunicipality'),
			options: new NamedAggregationOptions(
				bypassRbac: false,
				extraFilter: ['citizenServiceNumber' => '123457609']
			)
		);
	}//end testANarrowingFilterOnItIsRefused()

	/**
	 * A bypassing caller (a materialised aggregate reference) is refused too:
	 * it would store the value in clear on another object.
	 *
	 * @return void
	 */
	public function testABypassingAdhocMaxOverItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->runAdhocByRef(
			registerRef: 'brp',
			schemaRef: 'brp-person',
			query: AggregationQuery::create(metric: 'max', field: 'citizenServiceNumber'),
			bypassRbac: true
		);
	}//end testABypassingAdhocMaxOverItIsRefused()

	/**
	 * A bypassing declared aggregation grouping on it is refused too.
	 *
	 * @return void
	 */
	public function testABypassingDeclaredGroupByOnItIsRefused(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('shown only on request');

		$this->runner()->run(ref: new NamedAggregationRef(register: 'brp', schema: 'brp-person', name: 'byBsn'), options: new NamedAggregationOptions(bypassRbac: true));
	}//end testABypassingDeclaredGroupByOnItIsRefused()

	/**
	 * The control: trusted server code and a system operation are not refused,
	 * and an ordinary property is not affected.
	 *
	 * @return void
	 */
	public function testTrustedCodeAndOrdinaryPropertiesAreNotWithheld(): void {
		$reveal     = new ExplicitReveal();
		$visibility = new AggregateVisibility(rbac: null, logger: null, reveal: $reveal);
		$schema     = $this->schema();

		$this->assertTrue($visibility->isMaskedExplicit(schema: $schema, property: 'citizenServiceNumber'));
		$this->assertFalse(
			$reveal->trustedDuring(
				operation: fn (): bool => $visibility->isMaskedExplicit(schema: $schema, property: 'citizenServiceNumber')
			)
		);
		$this->assertFalse($visibility->isMaskedExplicit(schema: $schema, property: 'municipality'));
	}//end testTrustedCodeAndOrdinaryPropertiesAreNotWithheld()
}//end class
