<?php

/**
 * OpenRegister AppHost — LeafMcpProviders
 *
 * The MCP tool providers leaf apps named through {@see Bootstrap::register()}'s
 * `mcpProvider` option, keyed by app id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/or-mcp-registration-event/specs/mcp-discovery/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost;

/**
 * A leaf that adopts AppHost declares its provider class at registration; MCP
 * discovery resolves each from that leaf's own container. Every enabled app
 * registers on every request, so the map is complete before discovery reads it.
 */
final class LeafMcpProviders {

	/**
	 * App id => provider class.
	 *
	 * @var array<string, class-string>
	 */
	private static array $providers = [];

	/**
	 * Record the provider class one leaf named.
	 *
	 * @param string       $appId         Leaf app id.
	 * @param class-string $providerClass The leaf's IMcpToolProvider class.
	 *
	 * @return void
	 */
	public static function declare(string $appId, string $providerClass): void {
		self::$providers[$appId] = $providerClass;
	}//end declare()

	/**
	 * Every declared provider class, keyed by app id.
	 *
	 * @return array<string, class-string>
	 */
	public static function all(): array {
		return self::$providers;
	}//end all()

	/**
	 * Forget every declaration (tests only).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$providers = [];
	}//end reset()
}//end class
