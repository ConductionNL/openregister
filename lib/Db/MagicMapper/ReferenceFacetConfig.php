<?php

/**
 * OpenRegister ReferenceFacetConfig
 *
 * Reads the `_ref` part of a facet configuration: facets over a field of the
 * object a reference property points to (query-filter-through-a-reference).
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\ReferenceFilterParser;

/**
 * The facets a `_facets[_ref]` block asks for, in the filter's own names.
 *
 *     _facets[_ref][aanvrager][woonplaats][type]=terms
 *     _facets[_ref][aanvrager][woonplaats]=terms
 *     _facets[_ref][aanvrager][]=woonplaats
 *
 * Only terms facets: a chip list of the referenced field's values. Like the
 * filter it refuses rather than drops: a malformed block or another facet type
 * throws, naming the part, because an omitted facet reads as "no values".
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ReferenceFacetConfig {

	/**
	 * The facet type a referenced field supports.
	 */
	private const TYPE_TERMS = 'terms';

	/**
	 * The request path of the reference facet block, for messages.
	 */
	private const BLOCK_PATH = '_facets[' . ReferenceFilterParser::KEY . ']';

	/**
	 * Every facet the block asks for.
	 *
	 * @param mixed $config The `_ref` part of the facet configuration.
	 *
	 * @return array<int, array{property: string, field: string, config: array<mixed>}> The facets, in the order written.
	 *
	 * @throws InvalidArgumentException When the block is malformed or asks for another type.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function entries(mixed $config): array {
		if (is_array($config) === false || $config === [] || array_is_list($config) === true) {
			throw new InvalidArgumentException(self::BLOCK_PATH . ' must be an object of reference-property blocks, and it is not.');
		}

		$entries = [];
		foreach ($config as $property => $fields) {
			$entries = array_merge($entries, $this->entriesFor(property: (string)$property, fields: $fields));
		}

		return $entries;
	}//end entries()

	/**
	 * Refuse `_facets[_ref]` on a facet request across several schemas.
	 *
	 * A reference property belongs to one schema; across several there is no
	 * single referenced schema to count by.
	 *
	 * @param mixed $facetConfig The whole facet configuration of the request.
	 *
	 * @return void
	 *
	 * @throws RelatedRowFilterNotSupportedException When it carries a `_ref` block.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function refuseAcrossSchemas(mixed $facetConfig): void {
		if (is_array($facetConfig) === false || array_key_exists(ReferenceFilterParser::KEY, $facetConfig) === false) {
			return;
		}

		throw new RelatedRowFilterNotSupportedException(
			message: '\'_facets[' . ReferenceFilterParser::KEY . ']\' is not supported on a facet request across several schemas; narrow it to one schema.'
		);
	}//end refuseAcrossSchemas()

	/**
	 * The facets one reference property's block asks for.
	 *
	 * @param string $property The reference property.
	 * @param mixed  $fields   The fields: a list of names, or names to their configuration.
	 *
	 * @return array<int, array{property: string, field: string, config: array<mixed>}> The facets.
	 *
	 * @throws InvalidArgumentException When the block is malformed or asks for another type.
	 */
	private function entriesFor(string $property, mixed $fields): array {
		$path = sprintf('%s[%s]', self::BLOCK_PATH, $property);
		if (is_array($fields) === false || $fields === []) {
			throw new InvalidArgumentException(sprintf('%s must name at least one field of the referenced schema.', $path));
		}

		$entries = [];
		foreach ($fields as $name => $config) {
			[$field, $config] = self::namedField(name: $name, config: $config);
			if ($field === '') {
				throw new InvalidArgumentException(sprintf('%s names a field that is not a name.', $path));
			}

			$entries[] = ['property' => $property, 'field' => $field, 'config' => self::config(config: $config, path: sprintf('%s[%s]', $path, $field))];
		}

		return $entries;
	}//end entriesFor()

	/**
	 * One block entry as [field name, configuration]: a list item is a bare name without configuration.
	 *
	 * @param int|string $name   The entry key.
	 * @param mixed      $config The entry value.
	 *
	 * @return array{0: string, 1: mixed} The trimmed field name ('' when it is no name) and its configuration.
	 */
	private static function namedField(int|string $name, mixed $config): array {
		if (is_int($name) === true) {
			$name   = $config;
			$config = [];
		}

		if (is_string($name) === false) {
			return ['', $config];
		}

		return [trim($name), $config];
	}//end namedField()

	/**
	 * One facet's configuration, refusing a type other than terms.
	 *
	 * @param mixed  $config The configuration: a type name, an object with `type`, or nothing.
	 * @param string $path   The facet path, for the message.
	 *
	 * @return array<mixed> The configuration, with its type.
	 *
	 * @throws InvalidArgumentException When it asks for another type or is malformed.
	 */
	private static function config(mixed $config, string $path): array {
		$config = self::asObject(config: $config, path: $path);
		self::assertTerms(type: ($config['type'] ?? self::TYPE_TERMS), path: $path);

		$config['type'] = self::TYPE_TERMS;
		return $config;
	}//end config()

	/**
	 * A facet configuration as an object: nothing is `{}`, a type name is `{type}`.
	 *
	 * @param mixed  $config The configuration: a type name, an object with `type`, or nothing.
	 * @param string $path   The facet path, for the message.
	 *
	 * @return array<mixed> The configuration.
	 *
	 * @throws InvalidArgumentException When it is neither.
	 */
	private static function asObject(mixed $config, string $path): array {
		if ($config === null || $config === '') {
			return [];
		}

		if (is_string($config) === true) {
			return ['type' => $config];
		}

		if (is_array($config) === false) {
			throw new InvalidArgumentException(sprintf('%s must be a facet type or an object with one.', $path));
		}

		return $config;
	}//end asObject()

	/**
	 * Refuse a facet type other than terms.
	 *
	 * @param mixed  $type The configured type.
	 * @param string $path The facet path, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it asks for another type.
	 */
	private static function assertTerms(mixed $type, string $path): void {
		if ($type === self::TYPE_TERMS) {
			return;
		}

		$named = get_debug_type($type);
		if (is_scalar($type) === true) {
			$named = (string)$type;
		}

		throw new InvalidArgumentException(
			sprintf('%s: a facet through a reference counts terms; \'%s\' is not supported.', $path, $named)
		);
	}//end assertTerms()
}//end class
