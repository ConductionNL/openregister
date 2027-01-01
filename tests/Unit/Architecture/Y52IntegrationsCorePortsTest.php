<?php

/**
 * Integrations callers reach Core through Kernel ports (Y52).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Calendar\RegisterCalendarSources;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\LazySchemaCatalog;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Service\Integration\PropertyReferenceTypeValidator;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Each port is bound in Core's own map to the class behind Core's existing
 * interface, and the Integrations callers are typed against the ports.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
class Y52IntegrationsCorePortsTest extends TestCase {

	/**
	 * Core's existing interface extends the port and both resolve to one class.
	 *
	 * @return void
	 */
	public function testThePortsResolveToTheSameClassAsCoresInterfaces(): void {
		self::assertContains(SharePrincipalsInterface::class, class_implements(SharePrincipalDeriverInterface::class));
		self::assertSame(SharePrincipalDeriver::class, CoreServiceBindings::BINDINGS[SharePrincipalsInterface::class] ?? null);
		self::assertSame(CoreServiceBindings::BINDINGS[SharePrincipalDeriverInterface::class], CoreServiceBindings::BINDINGS[SharePrincipalsInterface::class]);

		self::assertContains(RegisterSchemaCatalogInterface::class, class_implements(SchemaCatalogInterface::class));
		self::assertSame(LazySchemaCatalog::class, DbRegistrar::bindings()[RegisterSchemaCatalogInterface::class] ?? null);
		self::assertSame(DbRegistrar::bindings()[SchemaCatalogInterface::class], DbRegistrar::bindings()[RegisterSchemaCatalogInterface::class]);

		self::assertContains(TenancyInterface::class, class_implements(OrganisationService::class));
		self::assertTrue(method_exists(TenancyInterface::class, 'userHasAccessToOrganisation'));
	}//end testThePortsResolveToTheSameClassAsCoresInterfaces()

	/**
	 * The callers and the type each constructor parameter now takes.
	 *
	 * @return array<string, array{class-string, string, class-string}>
	 */
	public static function callers(): array {
		return [
			'credential organisations' => [CredentialTokens::class, 'organisationService', TenancyInterface::class],
			'credential share lists' => [CredentialTokens::class, 'shareDeriver', SharePrincipalsInterface::class],
			'calendar catalog' => [RegisterCalendarSources::class, 'catalog', RegisterSchemaCatalogInterface::class],
			'reference type registry' => [PropertyReferenceTypeValidator::class, 'registry', IntegrationCatalogueInterface::class],
		];
	}//end callers()

	/**
	 * The caller's constructor parameter is typed against the port.
	 *
	 * @param class-string $class     The caller.
	 * @param string       $parameter The constructor parameter.
	 * @param class-string $port      The type it takes.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerTakesThePort(string $class, string $parameter, string $port): void {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$type = $candidate->getType();
				self::assertInstanceOf(ReflectionNamedType::class, $type);
				self::assertSame($port, $type->getName());
				return;
			}
		}

		self::fail($class.' has no constructor parameter $'.$parameter);
	}//end testTheCallerTakesThePort()
}//end class
