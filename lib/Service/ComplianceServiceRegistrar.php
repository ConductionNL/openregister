<?php

/**
 * ComplianceServiceRegistrar: the entry that binds the Compliance area's service interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ServiceAliases;
use OCA\OpenRegister\Service\Gdpr\GdprRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Binds the interfaces of the Compliance area's services: the archival,
 * audit, GDPR, e-Depot and hardening services, and the lower-area contracts
 * those classes implement. It then runs the GDPR registrar, so Application
 * reaches the Compliance wiring through this one entry.
 *
 * Application names this class only; the map lives in
 * ComplianceServiceBindings, inside the area.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class ComplianceServiceRegistrar {

	/**
	 * The interfaces callers type against, bound to their class.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return ComplianceServiceBindings::bindings();
	}//end bindings()

	/**
	 * Register every binding with the app container, the TenantKeyService, then the GDPR services.
	 *
	 * The GDPR registrar (the DSAR signer and the shared DSAR registries with
	 * their fail-closed defaults) registers only Compliance services, none of
	 * which any other registrar binds, so it runs at the end of the area's
	 * own binding.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		ServiceAliases::bind(context: $context, bindings: ComplianceServiceBindings::bindings());
		self::registerTenantKeyService(context: $context);
		GdprRegistrar::register(context: $context);
	}//end register()

	/**
	 * The TenantKeyService, which holds the per-tenant audit-trail HMAC keys.
	 *
	 * Compliance registers its own service here, so no other area names the
	 * class: the key rotation command reaches it through the Kernel port
	 * TenantKeyRotationInterface (bound in ComplianceServiceBindings).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	private static function registerTenantKeyService(IRegistrationContext $context): void {
		$context->registerService(
			TenantKeyService::class,
			static fn (ContainerInterface $container): TenantKeyService => new TenantKeyService(
				db: $container->get(IDBConnection::class),
				crypto: $container->get(ICrypto::class),
				logger: $container->get(LoggerInterface::class)
			)
		);
	}//end registerTenantKeyService()
}//end class
