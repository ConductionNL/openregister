<?php

/**
 * MCP Discovery Service
 *
 * Provides AI agents with tiered discovery of OpenRegister's API capabilities.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-1-discovery-catalog
 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
 * @spec openspec/specs/mcp-discovery/spec.md
 * @spec openspec/specs/mcp-discovery/spec.md
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\McpCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCP\IURLGenerator;

/**
 * McpDiscoveryService builds tiered API discovery responses for AI agents
 *
 * Tier 1: Compact catalog of capability areas (public, no auth).
 * Tier 2: Detailed endpoint docs with live data per capability (authenticated).
 *
 * @package OCA\OpenRegister\Service
 *
 * @psalm-suppress UnusedClass - Used via DI in McpController
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 */
class McpDiscoveryService implements McpCatalogueInterface {

	/**
	 * App name constant
	 *
	 * @var string
	 */
	private const APP_NAME = 'openregister';

	/**
	 * API version for MCP endpoints
	 *
	 * @var string
	 */
	private const API_VERSION = '1.0';

	/**
	 * What the platform is, for the Tier 1 catalog.
	 *
	 * @var string
	 */
	private const CATALOG_DESCRIPTION = 'A flexible data register platform for Nextcloud.'
		. ' Manages structured objects across registers and schemas'
		. ' with full CRUD, search, audit trails, file management, and AI capabilities.';

	/**
	 * Constructor
	 *
	 * @param RegisterSchemaCatalogInterface $catalog      Live register and schema data
	 * @param IURLGenerator                  $urlGenerator URL generator for building absolute URLs
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Get the base URL for this app's API
	 *
	 * @return string The base URL path
	 */
	private function getBaseUrl(): string {
		return $this->urlGenerator->linkToRoute(routeName: self::APP_NAME . '.dashboard.page');
	}//end getBaseUrl()

	/**
	 * Build a Tier 2 discovery URL for a capability
	 *
	 * @param string $capabilityId The capability identifier
	 *
	 * @return string The absolute URL
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-1-discovery-catalog
	 */
	private function getCapabilityHref(string $capabilityId): string {
		return $this->urlGenerator->linkToRoute(
			routeName: self::APP_NAME . '.mcp.discoverCapability',
			arguments: ['capability' => $capabilityId]
		);
	}//end getCapabilityHref()

	/**
	 * Get Tier 1 discovery catalog (public, no auth needed)
	 *
	 * Returns a compact overview of all capability areas with drill-down URLs.
	 *
	 * @return array<string, mixed> The discovery catalog
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-1-discovery-catalog
	 * @spec openspec/specs/mcp-discovery/spec.md
	 */
	#[\Override]
	public function getCatalog(): array {
		$capabilities = self::catalog(part: 'catalogCapabilities');

		// Add href to each capability.
		foreach ($capabilities as &$cap) {
			$cap['href'] = $this->getCapabilityHref(capabilityId: $cap['id']);
		}

		return [
			'version' => self::API_VERSION,
			'name' => 'OpenRegister',
			'description' => self::CATALOG_DESCRIPTION,
			'authentication' => self::catalog(part: 'catalogAuthentication'),
			'base_url' => $this->getBaseUrl(),
			'capabilities' => $capabilities,
		];
	}//end getCatalog()

	/**
	 * Get the list of valid capability IDs
	 *
	 * @return array<string> List of capability IDs
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-capability-coverage
	 */
	#[\Override]
	public function getCapabilityIds(): array {
		return self::catalog(part: 'capabilityIds');
	}//end getCapabilityIds()

	/**
	 * Get Tier 2 detail for a specific capability (authenticated)
	 *
	 * Returns detailed endpoint documentation and live context data.
	 *
	 * @param string $capability The capability ID
	 *
	 * @return array<string, mixed>|null The capability detail, or null if unknown
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 * @spec openspec/specs/mcp-discovery/spec.md
	 */
	#[\Override]
	public function getCapabilityDetail(string $capability): ?array {
		$builders = self::catalog(part: 'capabilityBuilders');

		if (isset($builders[$capability]) === false) {
			return null;
		}

		$method = $builders[$capability];
		return $this->$method();
	}//end getCapabilityDetail()

	/**
	 * Build the registers capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildRegistersCapability(): array {
		return [
			'id' => 'registers',
			'name' => 'Registers',
			'description' => 'Data containers that group schemas and their objects.',
			'context' => ['registers' => $this->catalogSummaries()->registers()],
			'endpoints' => self::catalog(part: 'registersEndpoints'),
		];
	}//end buildRegistersCapability()

	/**
	 * The live register and schema summaries of the catalog.
	 *
	 * @return McpCatalogSummaries
	 */
	private function catalogSummaries(): McpCatalogSummaries {
		return new McpCatalogSummaries(catalog: $this->catalog);
	}//end catalogSummaries()

	/**
	 * Build the schemas capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildSchemasCapability(): array {
		return [
			'id' => 'schemas',
			'name' => 'Schemas',
			'description' => 'JSON Schema definitions that define object structure.',
			'context' => ['schemas' => $this->catalogSummaries()->schemas()],
			'endpoints' => self::catalog(part: 'schemasEndpoints'),
		];
	}//end buildSchemasCapability()

	/**
	 * Build the objects capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildObjectsCapability(): array {
		return [
			'id' => 'objects',
			'name' => 'Objects',
			'description' => 'Data records stored in register/schema pairs.',
			'context' => ['registers' => $this->catalogSummaries()->registersWithSchemas()],
			'endpoints' => self::catalog(part: 'objectsEndpoints'),
		];
	}//end buildObjectsCapability()

	/**
	 * Build the search capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildSearchCapability(): array {
		return [
			'id' => 'search',
			'name' => 'Search',
			'description' => 'Full-text, semantic, and hybrid search across objects and files.',
			'context' => [],
			'endpoints' => self::catalog(part: 'searchEndpoints'),
		];
	}//end buildSearchCapability()

	/**
	 * Build the files capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildFilesCapability(): array {
		return [
			'id' => 'files',
			'name' => 'Files',
			'description' => 'File attachments on objects. Upload, download, text extraction, anonymization.',
			'context' => [],
			'endpoints' => self::catalog(part: 'filesEndpoints'),
		];
	}//end buildFilesCapability()

	/**
	 * Build the audit capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildAuditCapability(): array {
		return [
			'id' => 'audit',
			'name' => 'Audit Trails',
			'description' => 'Change history for objects.',
			'context' => [],
			'endpoints' => self::catalog(part: 'auditEndpoints'),
		];
	}//end buildAuditCapability()

	/**
	 * Build the bulk operations capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildBulkCapability(): array {
		return [
			'id' => 'bulk',
			'name' => 'Bulk Operations',
			'description' => 'Batch operations on objects within a register/schema pair.',
			'context' => [],
			'endpoints' => self::catalog(part: 'bulkEndpoints'),
		];
	}//end buildBulkCapability()

	/**
	 * Build the webhooks capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildWebhooksCapability(): array {
		return [
			'id' => 'webhooks',
			'name' => 'Webhooks',
			'description' => 'Event-driven HTTP callbacks triggered by object changes.',
			'context' => [],
			'endpoints' => self::catalog(part: 'webhooksEndpoints'),
		];
	}//end buildWebhooksCapability()

	/**
	 * Build the chat capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildChatCapability(): array {
		return [
			'id' => 'chat',
			'name' => 'AI Chat',
			'description' => 'Conversational AI assistant for querying register data.',
			'context' => [],
			'endpoints' => self::catalog(part: 'chatEndpoints'),
		];
	}//end buildChatCapability()

	/**
	 * Build the views capability detail
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
	 *
	 * @return array<string, mixed> Capability detail with endpoints and context
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-2-capability-detail-with-live-data
	 */
	private function buildViewsCapability(): array {
		return [
			'id' => 'views',
			'name' => 'Views',
			'description' => 'Saved search/filter configurations for reusable data views.',
			'context' => [],
			'endpoints' => self::catalog(part: 'viewsEndpoints'),
		];
	}//end buildViewsCapability()

	/**
	 * One part of the discovery catalogue, read once per process from mcp-discovery-catalog.json.
	 *
	 * @param string $part The part: catalogAuthentication, catalogCapabilities, capabilityIds, capabilityBuilders or an
	 *                     endpoint list such as registersEndpoints.
	 *
	 * @return array<mixed>
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md#requirement-tier-1-discovery-catalog
	 */
	private static function catalog(string $part): array {
		static $catalog = null;
		if ($catalog === null) {
			$catalog = json_decode((string) file_get_contents(__DIR__ . '/mcp-discovery-catalog.json'), true, 16, JSON_THROW_ON_ERROR);
		}

		return $catalog[$part];
	}//end catalog()
}//end class
