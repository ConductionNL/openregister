<?php

/**
 * Integrations reaches Compliance through lib/Kernel/Contracts/ only.
 *
 * The consumer authentication, the activity feed, the audit trail provider and
 * the connection report used to name Compliance's own classes (the token
 * context, the reader history, the GDPR provider registries). They now type
 * against contracts in lib/Kernel/Contracts/, and Compliance's own binding map
 * aliases each contract to the class that answered before. A missing alias is
 * a runtime 500 that no other unit test sees, so this test pins the binding as
 * well as the implementation and the callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\BackgroundJob\ConnectionSeamReportJob;
use OCA\OpenRegister\Kernel\Contracts\Compliance\IdentityVerifyProviderIdsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\RegulatorEscalateProviderIdsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableObjectHistoryInterface;
use OCA\OpenRegister\Service\Audit\TokenContext;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\AuthorizationTokens;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyProvider;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistry;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateProvider;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistry;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistryInterface;
use OCA\OpenRegister\Service\Integration\ActivityFeedService;
use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\AuditTrailProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * @coversNothing
 */
final class Y22IntegrationsComplianceSeamsTest extends TestCase {

	/**
	 * Each contract is aliased, in Compliance's own map, to the class that answered the callers before.
	 *
	 * @return void
	 */
	public function testEachContractIsBoundToTheClassThatAnsweredBefore(): void {
		$bindings = ComplianceServiceBindings::BINDINGS;

		$this->assertSame(TokenContext::class, $bindings[TokenAttributionContextInterface::class] ?? null);
		$this->assertSame(IdentityVerifyRegistry::class, $bindings[IdentityVerifyProviderIdsInterface::class] ?? null);
		$this->assertSame(RegulatorEscalateRegistry::class, $bindings[RegulatorEscalateProviderIdsInterface::class] ?? null);
		$this->assertSame($bindings[IdentityVerifyRegistryInterface::class], $bindings[IdentityVerifyProviderIdsInterface::class]);
		$this->assertSame($bindings[RegulatorEscalateRegistryInterface::class], $bindings[RegulatorEscalateProviderIdsInterface::class]);
		$this->assertArrayHasKey(ReadableObjectHistoryInterface::class, $bindings);
	}//end testEachContractIsBoundToTheClassThatAnsweredBefore()

	/**
	 * The bound classes implement the contracts, and the null provider ids did not change.
	 *
	 * @return void
	 */
	public function testTheBoundClassesImplementTheContracts(): void {
		$this->assertTrue(is_subclass_of(TokenContext::class, TokenAttributionContextInterface::class));
		$this->assertTrue(is_subclass_of(IdentityVerifyRegistry::class, IdentityVerifyProviderIdsInterface::class));
		$this->assertTrue(is_subclass_of(RegulatorEscalateRegistry::class, RegulatorEscalateProviderIdsInterface::class));

		$this->assertSame('or.default.identity-verify.null', IdentityVerifyProviderIdsInterface::NULL_PROVIDER_ID);
		$this->assertSame(IdentityVerifyProvider::NULL_PROVIDER_ID, IdentityVerifyProviderIdsInterface::NULL_PROVIDER_ID);
		$this->assertSame('or.default.regulator-escalate.null', RegulatorEscalateProviderIdsInterface::NULL_PROVIDER_ID);
		$this->assertSame(RegulatorEscalateProvider::NULL_PROVIDER_ID, RegulatorEscalateProviderIdsInterface::NULL_PROVIDER_ID);
	}//end testTheBoundClassesImplementTheContracts()

	/**
	 * The Integrations callers take the contracts in their constructors.
	 *
	 * @return void
	 */
	public function testTheCallersTypeAgainstTheContracts(): void {
		$this->assertSame(AuthorizationTokens::class, $this->parameterType(class: AuthorizationService::class, name: 'tokens'));
		$this->assertSame(TokenAttributionContextInterface::class, $this->parameterType(class: AuthorizationTokens::class, name: 'attribution'));
		$this->assertSame(ReadableObjectHistoryInterface::class, $this->parameterType(class: ActivityFeedService::class, name: 'history'));
		$this->assertSame(ReadableObjectHistoryInterface::class, $this->parameterType(class: AuditTrailProvider::class, name: 'history'));

		$this->assertSame(ReadableObjectHistoryInterface::class, BuiltinIntegrationServices::factories()[AuditTrailProvider::class]['history']);
	}//end testTheCallersTypeAgainstTheContracts()

	/**
	 * The connection report resolves the provider-id contracts, not Compliance's registries.
	 *
	 * @return void
	 */
	public function testTheConnectionReportNamesNoComplianceClass(): void {
		$source = (string)file_get_contents((string)(new ReflectionClass(ConnectionSeamReportJob::class))->getFileName());

		$this->assertStringContainsString('IdentityVerifyProviderIdsInterface::class', $source);
		$this->assertStringContainsString('RegulatorEscalateProviderIdsInterface::class', $source);
		$this->assertStringNotContainsString('Service\\Gdpr\\', $source);
	}//end testTheConnectionReportNamesNoComplianceClass()

	/**
	 * The declared type of one constructor parameter.
	 *
	 * @param string $class The class.
	 * @param string $name  The parameter name.
	 *
	 * @return string|null The type name, or null when the parameter is missing or untyped.
	 */
	private function parameterType(string $class, string $name): ?string {
		$constructor = (new ReflectionClass($class))->getConstructor();
		foreach (($constructor?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			if ($parameter->getName() === $name && $type instanceof ReflectionNamedType) {
				return $type->getName();
			}
		}

		return null;
	}//end parameterType()
}//end class
