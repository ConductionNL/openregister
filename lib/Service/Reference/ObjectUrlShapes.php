<?php

/**
 * OpenRegister Object URL Shapes
 *
 * Recognises and builds OpenRegister's canonical object-reference URLs from the
 * one list of shapes in object-url-shapes.json beside this class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

/**
 * The canonical object-reference URL shapes, read and written from one list.
 *
 * `parse()` (recognising) and `urls()` (building, for cache invalidation) both
 * iterate the same shapes, so a URL this class can recognise is always one it
 * can also build — see design.md D4 of the schema-scoped-smart-picker change.
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
final class ObjectUrlShapes {

	/**
	 * The UUID sub-pattern of every reference shape (standard v4 format).
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

	/**
	 * The shapes, read once from object-url-shapes.json. `pathTemplate` builds a URL
	 * (via `strtr()`); `pathPattern` is a `sprintf()` template for the recognising
	 * regex, with `%s` standing in for the UUID sub-pattern.
	 *
	 * @var array<int, array{name: string, pathTemplate: string, pathPattern: string}>|null
	 */
	private static ?array $shapes = null;

	/**
	 * Parse a reference URL into its register id, schema id and uuid.
	 *
	 * @param string $baseUrl       The instance's absolute base URL, without a trailing slash.
	 * @param string $referenceText The URL to parse.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts, or null when no shape matches
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	public function parse(string $baseUrl, string $referenceText): ?array {
		$escapedBase = preg_quote($baseUrl, '/');
		foreach ($this->shapes() as $shape) {
			$regex  = sprintf('/^%s(?:\/index\.php)?%s$/i', $escapedBase, sprintf($shape['pathPattern'], self::UUID_PATTERN));
			$parsed = $this->match(regex: $regex, referenceText: $referenceText);
			if ($parsed !== null) {
				return $parsed;
			}
		}

		return null;
	}//end parse()

	/**
	 * Every canonical URL of one object, one per shape.
	 *
	 * @param string                $baseUrl      The instance's absolute base URL, without a trailing slash.
	 * @param array<string, string> $placeholders The register id, schema id and uuid, keyed by placeholder.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	public function urls(string $baseUrl, array $placeholders): array {
		$urls = [];
		foreach ($this->shapes() as $shape) {
			$urls[] = $baseUrl . strtr($shape['pathTemplate'], $placeholders);
		}

		return $urls;
	}//end urls()

	/**
	 * The parts of a reference URL one shape's regex matches, or null.
	 *
	 * @param string $regex         The full regex of one reference shape.
	 * @param string $referenceText The URL to parse.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts or null
	 */
	private function match(string $regex, string $referenceText): ?array {
		if (preg_match($regex, $referenceText, $matches) !== 1) {
			return null;
		}

		return [
			'registerId' => (int)$matches[1],
			'schemaId' => (int)$matches[2],
			'uuid' => $matches[3],
		];
	}//end match()

	/**
	 * The canonical object-reference URL shapes.
	 *
	 * @return array<int, array{name: string, pathTemplate: string, pathPattern: string}>
	 */
	private function shapes(): array {
		if (self::$shapes === null) {
			$json = (string)file_get_contents(__DIR__ . '/object-url-shapes.json');
			self::$shapes = json_decode($json, true, 4, JSON_THROW_ON_ERROR)['shapes'];
		}

		return self::$shapes;
	}//end shapes()
}//end class
