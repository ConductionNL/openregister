<?php

/**
 * MagicObjectReferenceShape: the column shape of an object-typed schema property.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectHandling;
use Psr\Log\LoggerInterface;

/**
 * Decide whether an object property stores a reference (a UUID) or ordered JSON.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicObjectReferenceShape {

	/**
	 * Build the decider.
	 *
	 * @param LoggerInterface $logger Receives the detected references.
	 */
	public function __construct(private readonly LoggerInterface $logger) {
	}//end __construct()

	/**
	 * The column shape of an object property: a reference or ordered JSON.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Shape without name.
	 */
	public function shape(string $propertyName, array $propertyConfig): array {
		$reference = $this->resolveObjectReference(propertyConfig: $propertyConfig);
		if ($reference === null) {
			return ['type' => 'json_ordered', 'nullable' => true, 'comment' => 'Order-preserving JSON (object-typed schema property)'];
		}

		$this->logger->debug(
			message: '[MagicMapper] Detected object reference property, using VARCHAR for UUID storage',
			context: ['propertyName' => $propertyName, '$ref' => $propertyConfig['$ref'] ?? 'nested in items.oneOf', 'handling' => $reference]
		);

		return ['type' => 'string', 'length' => 255, 'nullable' => true, 'comment' => 'Object reference (UUID)'];
	}//end shape()

	/**
	 * The relating handling of a property that references another object, or
	 * null when it does not. Without a handling of its own, the first
	 * `items.oneOf` entry with a relating handling decides.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return string|null The handling (`related-object` or `related-schema`), or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectHandling::relates() is a pure enum-style helper
	 */
	private function resolveObjectReference(array $propertyConfig): ?string {
		$source = $propertyConfig;
		if (($propertyConfig['objectConfiguration']['handling'] ?? null) === null) {
			$source = $this->firstRelatingItem(propertyConfig: $propertyConfig) ?? $propertyConfig;
		}

		$handling = $source['objectConfiguration']['handling'] ?? null;
		if (isset($source['$ref']) === true && ObjectHandling::relates($handling) === true) {
			return $handling;
		}

		return null;
	}//end resolveObjectReference()

	/**
	 * The first `items.oneOf` entry with a relating handling.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return array|null The entry, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectHandling::relates() is a pure enum-style helper
	 */
	private function firstRelatingItem(array $propertyConfig): ?array {
		foreach ($propertyConfig['items']['oneOf'] ?? [] as $item) {
			$handling = $item['objectConfiguration']['handling'] ?? null;
			if ($handling !== null && ObjectHandling::relates($handling) === true) {
				return $item;
			}
		}

		return null;
	}//end firstRelatingItem()
}//end class
