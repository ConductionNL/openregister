<?php

/**
 * Registers and schemas as a shareable configuration type.
 *
 * The foundational case: a register and its schemas are themselves shareable
 * configuration. OpenRegister already knows how to package them — the
 * `ConfigurationService` exports a register (and its schemas) as a portable,
 * slug-keyed OpenAPI document, and imports one back. This type is a thin adapter
 * that exposes that proven export/import through the one federated-config seam,
 * so a register travels the same way a flow, a case type or a theme does.
 *
 * Publishing a register carries its structure, not its data: objects are
 * included only when the selection asks for it, and never any secret.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config\Types
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config\Types;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Config\BundleCrossingGuard;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Serialises and installs registers (with their schemas) through the engine.
 */
class RegisterSchemaShareableConfigType implements IShareableConfigType, RegisterSchemaShareableConfigTypeInterface {
	/**
	 * Constructor.
	 *
	 * @param RegisterServiceInterface $registerService Loads the register to share.
	 * @param ConfigurationTransferInterface $configService Exports and imports the bundle.
	 * @param BundleCrossingGuard $crossingGuard Judges the bundle's schemas for the caller.
	 * @param BundleManageGuard $manageGuard Refuses overwriting a definition the caller may not manage, and seeding objects.
	 */
	public function __construct(
		private readonly RegisterServiceInterface $registerService,
		private readonly ConfigurationTransferInterface $configService,
		private readonly BundleCrossingGuard $crossingGuard,
		private readonly BundleManageGuard $manageGuard,
	) {

	}//end __construct()

	/**
	 * The type id.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.registers';
	}//end getId()

	/**
	 * The display name.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return 'Registers & schemas';
	}//end getDisplayName()

	/**
	 * The discovery topic.
	 *
	 * @return string The topic.
	 */
	#[\Override]
	public function getTopic(): string {
		return 'openregister-register';
	}//end getTopic()

	/**
	 * Package a register (and its schemas) into a portable bundle.
	 *
	 * `$selection` is `{register: id|slug, includeObjects?: bool}`. The bundle is
	 * the slug-keyed OpenAPI document the ConfigurationService already produces —
	 * portable and instance-independent by construction.
	 *
	 * @param array $selection `{register, includeObjects?}`.
	 *
	 * @return array The exported configuration bundle.
	 *
	 * @throws UnexpectedValueException When no register is named or found.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function serialise(array $selection): array {
		$ref = trim((string)($selection['register'] ?? ''));
		if ($ref === '') {
			throw new UnexpectedValueException('Sharing registers needs a register.');
		}

		try {
			$register = $this->registerService->find(id: $ref);
		} catch (Throwable $e) {
			throw new UnexpectedValueException(sprintf('No register "%s".', $ref));
		}

		return $this->configService->exportConfig(
			input: $register,
			includeObjects: (bool)($selection['includeObjects'] ?? false)
		);

	}//end serialise()

	/**
	 * Install a register bundle into this instance.
	 *
	 * Reuses the app-import path (idempotent, slug-matched, version-gated) — the
	 * same one the shipped register descriptors use.
	 *
	 * @param array $bundle A configuration bundle produced by this type.
	 *
	 * @return array The import result (`{registers, schemas, ...}`).
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the bundle would change a register or schema the caller
	 *                                                              may not manage, or seeds objects.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function deserialise(array $bundle): array {
		$this->crossingGuard->assertAllowed(bundle: $bundle);
		$this->manageGuard->assertAllowed(bundle: $bundle);

		$version = (string)($bundle['info']['version'] ?? '1.0.0');

		return $this->configService->importApp(import: new AppImport(
			appId: 'openregister',
			data: $bundle,
			version: $version,
			force: false
		));

	}//end deserialise()
}//end class
