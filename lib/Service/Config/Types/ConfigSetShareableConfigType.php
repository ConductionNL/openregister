<?php

/**
 * A whole configuration SET as a shareable configuration type.
 *
 * Where {@see RegisterSchemaShareableConfigType} shares one register, a
 * configuration set is an app's worth of configuration at once — registers,
 * schemas, objects, views, flows, sources and mappings — the same multi-entity
 * bundle OpenBuild ships as an "app". OpenRegister already models this as a
 * {@see \OCA\OpenRegister\Db\Configuration}, and `ConfigurationService` already
 * exports it as one portable, slug-keyed OpenAPI document and imports it back.
 * This type exposes that through the federated-config seam, so a config set
 * travels — signed, broker-published, discoverable — the same way a single flow
 * or a marked schema does.
 *
 * A set is published as one file in a repo; a repo may hold many such files (many
 * sets), which is exactly the "config-set repo" shape. The repo may also carry an
 * app's own scaffolding (info.xml, bundle) — this type only reads/writes the
 * configuration document, never the surrounding app files.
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

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Config\BundleCrossingGuard;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\Config\IShareableConfigType;
use OCA\OpenRegister\Service\Config\ConfigurationRecords;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Serialises and installs a whole configuration set through the engine.
 */
class ConfigSetShareableConfigType implements IShareableConfigType, ConfigSetShareableConfigTypeInterface {
	/**
	 * Loads the configuration set to share.
	 *
	 * @var ConfigurationMapperInterface
	 */
	private readonly ConfigurationMapperInterface $configurationMapper;

	/**
	 * Exports and imports the set.
	 *
	 * @var ConfigurationTransferInterface
	 */
	private readonly ConfigurationTransferInterface $configService;

	/**
	 * Constructor.
	 *
	 * @param ConfigurationRecords $records       The configuration mapper and the service that exports and imports a set.
	 * @param BundleCrossingGuard  $crossingGuard Judges the bundle's schemas for the caller.
	 * @param BundleManageGuard    $manageGuard   Refuses overwriting a definition the caller may not manage, and seeding objects.
	 */
	public function __construct(
		ConfigurationRecords $records,
		private readonly BundleCrossingGuard $crossingGuard,
		private readonly BundleManageGuard $manageGuard,
	) {
		$this->configurationMapper = $records->configurationMapper;
		$this->configService       = $records->configurationService;
	}//end __construct()

	/**
	 * The type id.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.configset';
	}//end getId()

	/**
	 * The display name.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return 'Configuration set';
	}//end getDisplayName()

	/**
	 * The discovery topic.
	 *
	 * @return string The topic.
	 */
	#[\Override]
	public function getTopic(): string {
		return 'openregister-configset';
	}//end getTopic()

	/**
	 * Package a whole configuration set into a portable bundle.
	 *
	 * `$selection` is `{configuration: id}` (a Configuration id) or `{app: appId}`
	 * (the configuration an app owns), plus optional `{includeObjects?: bool}`.
	 *
	 * @param array $selection `{configuration|app, includeObjects?}`.
	 *
	 * @return array The exported multi-entity configuration bundle.
	 *
	 * @throws UnexpectedValueException When no set is named or found.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function serialise(array $selection): array {
		$configuration = $this->resolve(selection: $selection);

		return $this->configService->exportConfig(
			input: $configuration,
			includeObjects: (bool)($selection['includeObjects'] ?? false)
		);

	}//end serialise()

	/**
	 * Install a configuration set into this instance.
	 *
	 * Uses the generic JSON import (idempotent, slug-matched) so a set spanning
	 * several registers/schemas/objects/views installs as one unit.
	 *
	 * The importer refuses an import without a Configuration entity (it tracks
	 * what the import created on it), so the installed set gets one of its own,
	 * named after the bundle, before the import runs. `sourceType` is `store`:
	 * not a remote source, so the hourly update check leaves it alone.
	 *
	 * @param array $bundle A configuration bundle produced by this type.
	 *
	 * @return array The import result.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the bundle would change a register or schema the caller
	 *                                                              may not manage, or seeds objects.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 * @spec openspec/changes/configset-install-tracks-a-configuration/specs/federated-config-sharing/spec.md
	 */
	#[\Override]
	public function deserialise(array $bundle): array {
		$this->crossingGuard->assertAllowed(bundle: $bundle);
		$this->manageGuard->assertAllowed(bundle: $bundle);

		$version = (string)($bundle['info']['version'] ?? '1.0.0');

		return $this->configService->importFromJson(
			data: $bundle,
			configuration: $this->installedConfiguration(bundle: $bundle, version: $version),
			version: $version,
			force: false
		);

	}//end deserialise()

	/**
	 * Create the Configuration an installed set is tracked on.
	 *
	 * @param array  $bundle  The bundle being installed.
	 * @param string $version The bundle's version.
	 *
	 * @return Configuration The inserted configuration.
	 *
	 * @spec openspec/changes/configset-install-tracks-a-configuration/specs/federated-config-sharing/spec.md
	 */
	private function installedConfiguration(array $bundle, string $version): Configuration {
		$title = (string)($bundle['info']['title'] ?? 'Installed configuration set');
		$app   = (string)($bundle['x-openregister']['app'] ?? 'openregister');

		// Installing the same set again tracks it on the Configuration it already has.
		$existing = $this->installedBefore(app: $app, title: $title);
		if ($existing !== null) {
			return $this->configurationMapper->updateFromArray(id: (int)$existing->getId(), data: ['version' => $version]);
		}

		return $this->configurationMapper->createFromArray(
			[
				'title' => $title,
				'description' => (string)($bundle['info']['description'] ?? ''),
				'version' => $version,
				'sourceType' => 'store',
				'app' => $app,
				'registers' => [],
				'schemas' => [],
				'objects' => [],
			]
		);

	}//end installedConfiguration()

	/**
	 * Find the Configuration an earlier store install of the same set created.
	 *
	 * @param string $app   The app the set belongs to.
	 * @param string $title The set's title.
	 *
	 * @return Configuration|null The earlier install's configuration, or null.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	private function installedBefore(string $app, string $title): ?Configuration {
		$candidates = $this->configurationMapper->findByAppInOrganisation(app: $app, query: new ListQuery(limit: 200, offset: 0));
		foreach ($candidates as $candidate) {
			if ($candidate->getSourceType() === 'store' && $candidate->getTitle() === $title) {
				return $candidate;
			}
		}

		return null;

	}//end installedBefore()

	/**
	 * Resolve the Configuration a selection points at.
	 *
	 * @param array $selection `{configuration|app}`.
	 *
	 * @return \OCA\OpenRegister\Db\Configuration The configuration set.
	 *
	 * @throws UnexpectedValueException When nothing is named or found.
	 */
	private function resolve(array $selection) {
		$id = trim((string)($selection['configuration'] ?? ''));
		if ($id !== '' && ctype_digit($id) === true) {
			try {
				return $this->configurationMapper->find(id: (int)$id);
			} catch (Throwable $e) {
				throw new UnexpectedValueException(sprintf('No configuration set "%s".', $id));
			}
		}

		$app = trim((string)($selection['app'] ?? ''));
		if ($app !== '') {
			return $this->resolveByApp(app: $app);
		}

		throw new UnexpectedValueException('Sharing a configuration set needs a configuration id or an app.');
	}//end resolve()

	/**
	 * The first configuration set of an app in the active organisation.
	 *
	 * @param string $app The app id.
	 *
	 * @return \OCA\OpenRegister\Db\Configuration The configuration set.
	 *
	 * @throws UnexpectedValueException When the app has none.
	 */
	private function resolveByApp(string $app) {
		$found = $this->configurationMapper->findByAppInOrganisation(app: $app, query: new ListQuery(limit: 50, offset: 0));
		if ($found !== []) {
			return $found[0];
		}

		throw new UnexpectedValueException(sprintf('No configuration set for app "%s".', $app));
	}//end resolveByApp()
}//end class
