<?php

/**
 * OpenRegister SchemaImportSteps
 *
 * The optional services an imported schema passes through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\OasRequestValidatorInterface;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuardInterface;

/**
 * The shape check, the shipped-schema guard and the flow and webhook install of an imported
 * schema. Each is optional: without it the import behaves as it did before that step existed.
 *
 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
 */
final class SchemaImportSteps {

	/**
	 * Constructor.
	 *
	 * @param OasRequestValidatorInterface|null $shapeValidator Validates a schema's shape at import time.
	 * @param ShippedConfigurationGuardInterface|null $shippedGuard   Keeps local changes to an app-shipped schema.
	 * @param SchemaImportInstaller|null     $installer      Installs a schema's flows and webhooks when an
	 *                                                       import fired no SchemaUpdatedEvent.
	 * @param SchemaConfigurationCheckInterface|null $configurationCheck What a schema write stores a configuration as,
	 *                                                                   for comparing an import with the stored schema.
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly ?OasRequestValidatorInterface $shapeValidator = null,
		public readonly ?ShippedConfigurationGuardInterface $shippedGuard = null,
		public readonly ?SchemaImportInstaller $installer = null,
		public readonly ?SchemaConfigurationCheckInterface $configurationCheck = null,
	) {
	}//end __construct()

	/**
	 * The steps with the shape check on, as the app's import handler runs them.
	 *
	 * The validator comes from the container through its Kernel port, so the
	 * import steps do not name Core's implementation.
	 *
	 * @param OasRequestValidatorInterface   $shapeValidator Validates a schema's shape at import time.
	 * @param ShippedConfigurationGuardInterface|null $shippedGuard Keeps local changes to an app-shipped schema.
	 * @param SchemaImportInstaller|null     $installer    Installs a schema's flows and webhooks.
	 * @param SchemaConfigurationCheckInterface|null $configurationCheck What a schema write stores a configuration as.
	 *
	 * @return self
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function checkingShape(
		OasRequestValidatorInterface $shapeValidator,
		?ShippedConfigurationGuardInterface $shippedGuard,
		?SchemaImportInstaller $installer,
		?SchemaConfigurationCheckInterface $configurationCheck = null,
	): self {
		return new self(
			shapeValidator: $shapeValidator,
			shippedGuard: $shippedGuard,
			installer: $installer,
			configurationCheck: $configurationCheck
		);
	}//end checkingShape()
}//end class
