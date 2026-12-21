<?php

/**
 * OpenRegister store install report
 *
 * The report a federated store install answers: refused, failed, or the
 * components the shareable type installed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Store
 * @package  OCA\OpenRegister\AppHost\Store
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Store;

/**
 * Builds the install report of a federated store install.
 */
final class StoreInstallReport {
	/**
	 * The report of a bundle refused because its source is not trusted.
	 *
	 * @param array  $ref    The resolved bundle.
	 * @param string $source The bundle's source.
	 *
	 * @return array{success: bool, components: array<int, array<string, string>>}
	 */
	public function refused(array $ref, string $source): array {
		return $this->failure(
			component: [
				'schema' => (string)($ref['typeId'] ?? ''),
				'status' => 'refused',
				'message' => sprintf('This organisation does not trust %s as a store source.', $source),
			]
		);
	}//end refused()

	/**
	 * An install report of one component that did not install.
	 *
	 * @param array<string, string> $component The component's report line.
	 *
	 * @return array{success: bool, components: array<int, array<string, string>>}
	 */
	public function failure(array $component): array {
		return [
			'success' => false,
			'components' => [$component],
		];
	}//end failure()

	/**
	 * The components a successful install reports, the type itself when it named none.
	 *
	 * @param array  $result The type's install result.
	 * @param string $typeId The type the bundle was installed through.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function installed(array $result, string $typeId): array {
		$components = [];
		foreach ($this->installedEntries(result: $result) as $entry) {
			$components[] = ['schema' => $this->componentName(entry: $entry, fallback: $typeId), 'status' => 'installed', 'message' => ''];
		}

		if ($components === []) {
			$components[] = $this->nothingNamed(result: $result, typeId: $typeId);
		}

		return $components;
	}//end installed()

	/**
	 * The one report line of an install whose result named no component.
	 *
	 * A type that lists an empty `installed` wrote nothing: say so rather than
	 * report the type itself as installed (integriq-a5, 10 Dec). A result
	 * without a readable list keeps naming the type, as its shape tells nothing.
	 *
	 * @param array  $result The type's install result.
	 * @param string $typeId The type the bundle was installed through.
	 *
	 * @return array<string, string>
	 */
	private function nothingNamed(array $result, string $typeId): array {
		if (($result['installed'] ?? null) === []) {
			return [
				'schema' => $typeId,
				'status' => FederatedStoreCatalog::STATUS_NOTHING_INSTALLED,
				'message' => 'The install ran, but the bundle wrote nothing.',
			];
		}

		return ['schema' => $typeId, 'status' => 'installed', 'message' => ''];
	}//end nothingNamed()

	/**
	 * The entries a type's install result lists as installed, none when it lists nothing readable.
	 *
	 * @param array $result The type's install result.
	 *
	 * @return array
	 */
	private function installedEntries(array $result): array {
		$installed = ($result['installed'] ?? []);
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
	 * @param mixed  $entry    One entry from the type's install result.
	 * @param string $fallback The type id, used when the entry names nothing.
	 *
	 * @return string The component name.
	 */
	private function componentName(mixed $entry, string $fallback): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['type'] ?? $fallback);
		}

		return $fallback;
	}//end componentName()
}//end class
