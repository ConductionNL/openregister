<?php

/**
 * The `configuration` of a connector source, whatever shape the source came in.
 *
 * Split out of ExternalIntegrationRouter, which keeps routing calls; this class
 * only reads a source's configuration array. Stateless.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/integration-mock-mode/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * Reads the configuration array of a resolved source entity or array.
 */
class IntegrationSourceConfiguration {

	/**
	 * Read the `configuration` array off a resolved OpenConnector source,
	 * whatever concrete shape the SourceMapper handed back. OpenConnector
	 * sources are OpenRegister `ObjectEntity` objects whose payload lives
	 * under `getObject()`; older builds returned a plain array or a
	 * `jsonSerialize`-able entity. This reads the `configuration` sub-array
	 * (where the mock flag + canned fixture live) defensively across all
	 * three shapes, returning an empty array when there is none.
	 *
	 * This is the ONLY place the router introspects the source body — and it
	 * reads transport configuration only (never a credential), so the mock
	 * short-circuit stays foundation-safe and additive.
	 *
	 * @param mixed $source The resolved source entity.
	 *
	 * @return array<string,mixed> The source's `configuration` array (possibly empty).
	 *
	 * @spec openspec/changes/integration-mock-mode/tasks.md
	 */
	public function read($source): array {
		if (is_array($source) === true) {
			return $this->configurationOf(data: $source);
		}

		if (is_object($source) === false) {
			return [];
		}

		return $this->objectConfiguration(source: $source);
	}//end read()

	/**
	 * The configuration of a source object: through getObject(), jsonSerialize()
	 * or getConfiguration(), in that order of preference.
	 *
	 * @param object $source The source object.
	 *
	 * @return array<string,mixed> The configuration (possibly empty).
	 */
	private function objectConfiguration(object $source): array {
		if (method_exists($source, 'getObject') === true) {
			return $this->configurationOf(data: $source->getObject());
		}

		if (method_exists($source, 'jsonSerialize') === true) {
			return $this->configurationOf(data: $source->jsonSerialize());
		}

		if (method_exists($source, 'getConfiguration') === true) {
			return $this->arrayOrEmpty(value: $source->getConfiguration());
		}

		return [];
	}//end objectConfiguration()

	/**
	 * The `configuration` of serialized source data.
	 *
	 * @param mixed $data The source data.
	 *
	 * @return array<string,mixed> The configuration (possibly empty).
	 */
	private function configurationOf(mixed $data): array {
		if (is_array($data) === false) {
			return [];
		}

		return $this->arrayOrEmpty(value: ($data['configuration'] ?? []));
	}//end configurationOf()

	/**
	 * The value when it is an array, else an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 *
	 * @spec openspec/changes/integration-mock-mode/tasks.md
	 */
	public function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end arrayOrEmpty()
}//end class
