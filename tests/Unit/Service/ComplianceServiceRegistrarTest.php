<?php

/**
 * The Compliance area binds its own service interfaces, each once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\CascadeRetentionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectArchivalMetadataInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchTrailRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableObjectHistoryInterface;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ComplianceServiceRegistrar;
use OCA\OpenRegister\Service\Gdpr\GdprRegistrar;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\TenantKeyService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

#[CoversClass(\OCA\OpenRegister\Service\ComplianceServiceRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Service\ComplianceServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\GdprRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
#[UsesClass(\OCA\OpenRegister\Service\TenantKeyService::class)]
final class ComplianceServiceRegistrarTest extends TestCase {

	/**
	 * The registrar aliases exactly the bindings of its map.
	 *
	 * @return void
	 */
	public function testTheRegistrarAliasesEveryBindingOfItsMap(): void {
		$context = new RecordingRegistrationContext();
		ComplianceServiceRegistrar::register(context: $context);

		$this->assertNotSame([], ComplianceServiceRegistrar::bindings());
		$this->assertSame(ComplianceServiceRegistrar::bindings(), array_column($context->aliases, 'target', 'alias'));
	}//end testTheRegistrarAliasesEveryBindingOfItsMap()

	/**
	 * Every bound class implements its interface.
	 *
	 * @return void
	 */
	public function testEveryBindingIsImplementedByItsClass(): void {
		foreach (ComplianceServiceRegistrar::bindings() as $interface => $class) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * ContractBindings no longer binds any of these interfaces.
	 *
	 * @return void
	 */
	public function testContractBindingsDoesNotBindThemAgain(): void {
		$twice = array_intersect_key(ComplianceServiceRegistrar::bindings(), ContractBindings::bindings());
		$this->assertSame([], $twice);
	}//end testContractBindingsDoesNotBindThemAgain()

	/**
	 * register() registers the TenantKeyService, then exactly what the GDPR registrar registers, in its order.
	 *
	 * @return void
	 */
	public function testRegisterEndsWithTheGdprServices(): void {
		$entry = new RecordingRegistrationContext();
		ComplianceServiceRegistrar::register(context: $entry);
		$direct = new RecordingRegistrationContext();
		GdprRegistrar::register(context: $direct);

		$this->assertNotSame([], $direct->services);
		$this->assertSame(TenantKeyService::class, $entry->services[0]);
		$this->assertSame($direct->services, array_slice($entry->services, 1));
		$this->assertSame(ComplianceServiceBindings::bindings(), array_column($entry->aliases, 'target', 'alias'));
	}//end testRegisterEndsWithTheGdprServices()

	/**
	 * Compliance builds the TenantKeyService itself, from the database, the crypto service and the logger.
	 *
	 * @return void
	 */
	public function testRegisterBuildsTheTenantKeyService(): void {
		$context = new RecordingRegistrationContext();
		ComplianceServiceRegistrar::register(context: $context);

		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				return $this->createMock($id);
			}
		);

		$service = ($context->factories[TenantKeyService::class])($container);

		$this->assertInstanceOf(TenantKeyService::class, $service);
		$this->assertSame([IDBConnection::class, ICrypto::class, LoggerInterface::class], $asked);
	}//end testRegisterBuildsTheTenantKeyService()

	/**
	 * The object search records its trails through the Core port the search trail service answers.
	 *
	 * @return void
	 */
	public function testTheObjectSearchRecordsThroughThePort(): void {
		$this->assertSame(SearchTrailService::class, ComplianceServiceRegistrar::bindings()[SearchTrailRecorderInterface::class] ?? null);

		$parameter = null;
		foreach ((new ReflectionMethod(SearchTrailServices::class, '__construct'))->getParameters() as $candidate) {
			if ($candidate->getName() === 'searchTrailService') {
				$parameter = $candidate;
			}
		}

		$this->assertNotNull($parameter);
		$type = $parameter->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(SearchTrailRecorderInterface::class, $type->getName());
	}//end testTheObjectSearchRecordsThroughThePort()

	/**
	 * The Core read purpose-guard port, which relation reads ask per table, is answered by the doelbinding guard.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function testTheReadPurposeGuardPortIsAnsweredByThePurposeGuard(): void {
		$this->assertSame(PurposeGuard::class, (ComplianceServiceRegistrar::bindings()[ReadPurposeGuardInterface::class] ?? null));
	}//end testTheReadPurposeGuardPortIsAnsweredByThePurposeGuard()

	/**
	 * The Core readable-history port, which the object API asks for a reader's audit trail, is answered by the reader history.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-history-of-one-object-is-readable-by-whoever-may-read-that-object
	 */
	public function testTheReadableHistoryPortIsAnsweredByTheReaderHistory(): void {
		$this->assertSame(ObjectHistoryForReaders::class, (ComplianceServiceRegistrar::bindings()[ReadableObjectHistoryInterface::class] ?? null));
		$this->assertTrue(is_subclass_of(ObjectHistoryForReadersInterface::class, ReadableObjectHistoryInterface::class));
	}//end testTheReadableHistoryPortIsAnsweredByTheReaderHistory()

	public function testTheCascadeAsksTheArchivalRetentionGuard(): void {
		$this->assertSame(ArchivalRetentionGuard::class, ComplianceServiceRegistrar::bindings()[CascadeRetentionCheckInterface::class]);
	}//end testTheCascadeAsksTheArchivalRetentionGuard()

	/**
	 * The save path's archival metadata port is answered by the TMLO service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tmlo-auto-populate/spec.md
	 */
	public function testTheArchivalMetadataPortIsAnsweredByTheTmloService(): void {
		$this->assertSame(TmloService::class, (ComplianceServiceRegistrar::bindings()[ObjectArchivalMetadataInterface::class] ?? null));
	}//end testTheArchivalMetadataPortIsAnsweredByTheTmloService()

	/**
	 * The anonymisation's reseal of the audit chain is answered by the audit hash service, bound in this area's map only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
	 */
	public function testTheAuditResealPortIsAnsweredByTheAuditHashService(): void {
		$this->assertSame(AuditHashService::class, (ComplianceServiceRegistrar::bindings()[AuditResealInterface::class] ?? null));
		$this->assertArrayNotHasKey(AuditResealInterface::class, ContractBindings::bindings());
		$this->assertTrue(is_subclass_of(object_or_class: AuditHashService::class, class: AuditResealInterface::class));
	}//end testTheAuditResealPortIsAnsweredByTheAuditHashService()
}//end class
