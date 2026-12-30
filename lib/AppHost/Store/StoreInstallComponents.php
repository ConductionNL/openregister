<?php

/**
 * StoreInstallComponents: the components a store install reports as installed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Store
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Store;

/**
 * Reads a shareable type's install result into the report lines of
 * {@see FederatedStoreCatalog::install()}: one per installed component, or the
 * type itself when the result names none.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class StoreInstallComponents {

	/**
	 * Constructor.
	 *
	 * @param array  $result The type's install result.
	 * @param string $typeId The type the bundle was installed through.
	 */
	public function __construct(
		private readonly array $result,
		private readonly string $typeId,
	) {
	}//end __construct()

	/**
	 * The components a successful install reports, the type itself when it named none.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function lines(): array {
		$components = [];
		foreach ($this->installedEntries() as $entry) {
			$components[] = ['schema' => $this->componentName(entry: $entry), 'status' => 'installed', 'message' => ''];
		}

		if ($components === []) {
			$components[] = $this->typeComponent();
		}

		return $components;
	}//end lines()

	/**
	 * The one component reported when the result names no installed component: the type itself.
	 *
	 * A type that lists an empty `installed` wrote nothing: say so rather than
	 * report the type itself as installed (integriq-a5, 10 Dec). A result
	 * without a readable list keeps naming the type, as its shape tells nothing.
	 *
	 * @return array{schema: string, status: string, message: string}
	 */
	private function typeComponent(): array {
		if (($this->result['installed'] ?? null) === []) {
			return [
				'schema'  => $this->typeId,
				'status'  => FederatedStoreCatalog::STATUS_NOTHING_INSTALLED,
				'message' => 'The install ran, but the bundle wrote nothing.',
			];
		}

		return ['schema' => $this->typeId, 'status' => 'installed', 'message' => ''];
	}//end typeComponent()

	/**
	 * The entries the install result lists as installed, none when it lists nothing readable.
	 *
	 * @return array
	 */
	private function installedEntries(): array {
		$installed = ($this->result['installed'] ?? []);
		if (is_array($installed) === false) {
			$installed = [];
		}

		return $installed;
	}//end installedEntries()

	/**
	 * Name one installed component for the report.
	 *
	 * A type reports what it installed in its own terms: some return plain
	 * names, others return descriptors. Both are read here rather than
	 * assuming one shape.
	 *
	 * @param mixed $entry One entry from the type's install result.
	 *
	 * @return string The component name, the type id when the entry names nothing.
	 */
	private function componentName(mixed $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['type'] ?? $this->typeId);
		}

		return $this->typeId;
	}//end componentName()
}//end class
