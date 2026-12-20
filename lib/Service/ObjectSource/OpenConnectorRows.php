<?php

/**
 * OpenConnectorRows — the rows of an OpenConnector list body at a dot path.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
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
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * Reads the rows out of a decoded list body.
 *
 * Built by {@see OpenConnectorHttpProvider::rows()}: a body that is itself a
 * list is the rows; otherwise the declared `results` dot path is followed, and
 * only the array entries there count as rows.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
final class OpenConnectorRows {

	/**
	 * The rows of a list body at a dot path; a body that is itself a list is the rows.
	 *
	 * @param array<mixed> $body The decoded body.
	 * @param string       $path The dot path, e.g. `_embedded.adressen`.
	 *
	 * @return array<int|string, array<string, mixed>>
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function of(array $body, string $path): array {
		$node = $body;
		if (array_is_list($body) === false) {
			$node = $this->atPath(node: $body, path: $path);
		}

		if (is_array($node) === false) {
			return [];
		}

		return array_filter($node, 'is_array');
	}//end of()

	/**
	 * The value at a dot path; null when a segment is missing.
	 *
	 * @param array<mixed> $node The decoded body.
	 * @param string       $path The dot path.
	 *
	 * @return mixed
	 */
	private function atPath(array $node, string $path): mixed {
		foreach (explode('.', $path) as $segment) {
			if (is_array($node) === false || array_key_exists($segment, $node) === false) {
				return null;
			}

			$node = $node[$segment];
		}

		return $node;
	}//end atPath()
}//end class
