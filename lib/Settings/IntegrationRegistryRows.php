<?php

/**
 * IntegrationRegistryRows: the rows of the integration registry table on the
 * Integrations tab of the admin page.
 *
 * One row per registered IntegrationProvider with:
 *   - id / label / group
 *   - storage strategy (magic-column / link-table / external / query-time)
 *   - required NC app + isEnabled() result
 *   - OpenConnector source (for external providers) + auth status
 *   - "Test connection" link (for external providers)
 *   - "Configure" deep-link into OpenConnector's credential UI
 *
 * Per AD-15: OpenRegister hosts the unified admin surface; the
 * actual credential flows live in OpenConnector. These rows never
 * touch credentials directly; they link out to the right
 * OpenConnector source page.
 *
 * Until admin-settings-tabs this was a second, PHP-rendered admin form
 * (IntegrationsAdminSettings); the rows are now served to the admin page by
 * IntegrationRegistryController.
 *
 * @category Settings
 * @package  OCA\OpenRegister\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pluggable-integration-registry/tasks.md#task-23
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Settings;

use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationCatalogueInterface;
use OCA\OpenRegister\Support\FleetAppId;

/**
 * The integration registry overview + auth status, one row per provider.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
 */
class IntegrationRegistryRows {
	/**
	 * Constructor.
	 *
	 * @param IntegrationCatalogueInterface $registry Integration registry.
	 * @param ExternalIntegrationRouterInterface $router External router (for probe()).
	 * @param IntegrationLinks $links NC app manager and URL generator (Configure deep-link).
	 *
	 * @return void
	 */
	public function __construct(
		private IntegrationCatalogueInterface $registry,
		private ExternalIntegrationRouterInterface $router,
		private IntegrationLinks $links,
	) {
	}//end __construct()

	/**
	 * Build the array of integration descriptors the table renders.
	 *
	 * Each row contains everything the table needs:
	 *   id, label, group, storage, requiredApp, requiredAppOk, enabled,
	 *   isExternal, status, authStatus, message, openConnectorSource,
	 *   configureUrl, testConnectionUrl.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/admin-settings/spec.md#requirement-the-integration-registry-is-a-tab-of-the-page-not-a-second-admin-form
	 */
	public function rows(): array {
		$rows = [];
		foreach ($this->registry->list() as $provider) {
			$rows[] = $this->describe(provider: $provider);
		}

		return $rows;
	}//end rows()

	/**
	 * Describe a single provider as a renderable row.
	 *
	 * @param IntegrationProvider $provider Provider.
	 *
	 * @return array<string,mixed>
	 */
	private function describe(IntegrationProvider $provider): array {
		$health = $this->probeHealth(provider: $provider);
		$links = $this->linksOf(provider: $provider);

		return array_merge(
			$this->identityOf(provider: $provider),
			[
				'authStatus' => $health['authStatus'] ?? null,
				'status' => $health['status'] ?? null,
				'message' => $health['message'] ?? null,
			],
			$links
		);
	}//end describe()

	/**
	 * The provider's identity, storage and required-app columns of its row.
	 *
	 * @param IntegrationProvider $provider Provider.
	 *
	 * @return array<string,mixed>
	 */
	private function identityOf(IntegrationProvider $provider): array {
		$requiredApp = $provider->getRequiredApp();

		return [
			'id' => $provider->getId(),
			'label' => $provider->getLabel(),
			'group' => $provider->getGroup() ?? '',
			'storage' => $provider->getStorageStrategy(),
			'requiredApp' => $requiredApp,
			'requiredAppOk' => ($requiredApp === null || $this->links->appManager->isInstalled($requiredApp)),
			'enabled' => $provider->isEnabled(),
			'isExternal' => self::isExternal(provider: $provider),
			'openConnectorSource' => $provider->getOpenConnectorSource(),
		];
	}//end identityOf()

	/**
	 * The configure and test-connection links of the row; both null for a native provider.
	 *
	 * @param IntegrationProvider $provider Provider.
	 *
	 * @return array{configureUrl: ?string, testConnectionUrl: ?string}
	 */
	private function linksOf(IntegrationProvider $provider): array {
		if (self::isExternal(provider: $provider) === false) {
			return [
				'configureUrl' => null,
				'testConnectionUrl' => null,
			];
		}

		return [
			'configureUrl' => $this->configureUrlOf(provider: $provider),
			'testConnectionUrl' => $this->links->urlGenerator->linkToOCSRouteAbsolute(
				'openregister.integrations.show',
				['id' => $provider->getId()]
			),
		];
	}//end linksOf()

	/**
	 * The deep-link into the provider's OpenConnector source, or null when it names none.
	 *
	 * @param IntegrationProvider $provider An external provider.
	 *
	 * @return string|null
	 */
	private function configureUrlOf(IntegrationProvider $provider): ?string {
		$sourceId = $provider->getOpenConnectorSource();
		if ($sourceId === null) {
			return null;
		}

		return $this->buildOpenConnectorConfigureUrl(sourceId: $sourceId);
	}//end configureUrlOf()

	/**
	 * Whether the provider stores its data in an external system.
	 *
	 * @param IntegrationProvider $provider Provider.
	 *
	 * @return bool
	 */
	private static function isExternal(IntegrationProvider $provider): bool {
		return ($provider->getStorageStrategy() === 'external');
	}//end isExternal()

	/**
	 * Resolve the provider's health descriptor.
	 *
	 * External providers go through the router's `probe()` so failure
	 * modes match what runtime callers will see. Native providers use
	 * their own `health()` method (typically a static "ok" shape).
	 *
	 * @param IntegrationProvider $provider Provider.
	 *
	 * @return array{status: string, authStatus: string, message: ?string}
	 */
	private function probeHealth(IntegrationProvider $provider): array {
		if ($provider->getStorageStrategy() === 'external') {
			return $this->router->probe($provider);
		}

		try {
			return $provider->health();
		} catch (\Throwable $e) {
			return [
				'status' => 'unavailable',
				'authStatus' => 'unknown',
				'message' => 'Provider health check threw',
			];
		}
	}//end probeHealth()

	/**
	 * Build the deep-link into OpenConnector's source-edit screen.
	 *
	 * OpenConnector exposes its sources at
	 * `/apps/openconnector/sources/{sourceId}`; this helper builds
	 * the absolute URL. When OpenConnector isn't installed we fall
	 * back to the OpenConnector landing app entry so admins land on
	 * an install/enable banner instead of a 404.
	 *
	 * @param string $sourceId OpenConnector source id declared by
	 *                         the provider.
	 *
	 * @return string Absolute URL.
	 */
	private function buildOpenConnectorConfigureUrl(string $sourceId): string {
		// The app answers to `integriq` on development and `openconnector` on
		// beta/main. Every one of the three references below is keyed on the
		// registered app id — the install check, the route name, and the path —
		// so all three resolve from the same id rather than a hardcoded name.
		$appId = FleetAppId::resolve($this->links->appManager, 'integriq');
		if ($appId === null) {
			return $this->links->urlGenerator->getAbsoluteURL('/index.php/settings/apps/integration/openconnector');
		}

		return $this->sourceUrl(appId: $appId, sourceId: $sourceId);
	}//end buildOpenConnectorConfigureUrl()

	/**
	 * The absolute URL of a source's page in the installed OpenConnector app.
	 *
	 * @param string $appId    The app id OpenConnector is registered under.
	 * @param string $sourceId The source's id.
	 *
	 * @return string Absolute URL.
	 */
	private function sourceUrl(string $appId, string $sourceId): string {
		try {
			return $this->links->urlGenerator->linkToRouteAbsolute(
				$appId.'.sources.show',
				['id' => $sourceId]
			);
		} catch (\Throwable $e) {
			// OpenConnector's route names have varied across versions —
			// fall back to the source-edit URL by convention.
			return $this->links->urlGenerator->getAbsoluteURL(
				sprintf('/index.php/apps/%s/sources/%s', $appId, rawurlencode($sourceId))
			);
		}
	}//end sourceUrl()
}//end class
