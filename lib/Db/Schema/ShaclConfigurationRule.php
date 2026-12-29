<?php

/**
 * ShaclConfigurationRule: the value rules of a schema's `configuration.shacl` block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;

/**
 * Checks the `shacl` block on every schema save (design 3.1 to 3.3).
 *
 * The four scalar keys take only their allowed values, `shapes` is a list of
 * slices with exactly the keys of design 3.1, and the size caps hold: one
 * slice body at most 256 KiB, all of a schema's slices at most 1 MiB, at
 * most 20 slices. An unknown key anywhere in the block is refused, never
 * dropped. A passing block is stored as given, `source.importedBy` included.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclConfigurationRule
{

	/**
	 * The configuration key this rule checks.
	 *
	 * @var string
	 */
	public const KEY = 'shacl';

	/**
	 * One slice's body, at most.
	 *
	 * @var integer
	 */
	public const SLICE_BYTES = 262144;

	/**
	 * All slices of one schema together, at most.
	 *
	 * @var integer
	 */
	public const SCHEMA_BYTES = 1048576;

	/**
	 * Slices on one schema, at most.
	 *
	 * @var integer
	 */
	public const MAX_SLICES = 20;

	/**
	 * The scalar keys of the block and the values each allows.
	 *
	 * @var array<string, array<int, mixed>>
	 */
	private const SCALARS = [
		'mode'              => ['off', 'warn', 'enforce'],
		'neighbourDepth'    => [0, 1, 2],
		'sparqlConstraints' => ['report', 'fail'],
		'closedShape'       => [true, false],
	];

	/**
	 * The keys of one slice (design 3.1).
	 *
	 * @var array<int, string>
	 */
	private const SLICE_KEYS = ['uuid', 'title', 'format', 'body', 'sha256', 'shapeCount', 'targetIris', 'source'];

	/**
	 * The keys a slice's `source` may carry.
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_KEYS = ['kind', 'provider', 'reference', 'url', 'version', 'fetchedAt', 'license', 'importedBy'];

	/**
	 * Where a slice came from.
	 *
	 * @var array<int, string>
	 */
	private const SOURCE_KINDS = ['upload', 'url', 'provider', 'generated'];

	/**
	 * The formats a slice body is written in.
	 *
	 * @var array<int, string>
	 */
	private const FORMATS = ['turtle', 'jsonld'];

	/**
	 * Constructor.
	 *
	 * @param ShaclShapesBodyCheckInterface|null $bodies Refuses a slice body that does not parse; null checks the shape only.
	 */
	public function __construct(
		private readonly ?ShaclShapesBodyCheckInterface $bodies = null,
	) {
	}//end __construct()

	/**
	 * Check a `shacl` block.
	 *
	 * @param mixed $value The block as given.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid or shapes_too_large.
	 *
	 * @return array<string, mixed> The block, unchanged.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function validate(mixed $value): array {
		$block = $this->map(value: $value, key: self::KEY);
		foreach ($block as $key => $entry) {
			$this->entry(key: (string) $key, value: $entry);
		}

		return $block;
	}//end validate()

	/**
	 * Check one key of the block.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value Its value.
	 *
	 * @throws ShaclConfigurationException When the key is unknown or its value is not allowed.
	 *
	 * @return void
	 */
	private function entry(string $key, mixed $value): void {
		if ($key === 'shapes') {
			$this->shapes(value: $value);
			return;
		}

		if (array_key_exists($key, self::SCALARS) === false) {
			throw $this->invalid(key: $key, message: 'The shacl block has no key "'.$key.'".');
		}

		if (in_array($value, self::SCALARS[$key], true) === false) {
			throw $this->invalid(key: $key, message: 'shacl.'.$key.' must be one of: '.implode(', ', array_map('json_encode', self::SCALARS[$key])).'.');
		}
	}//end entry()

	/**
	 * Check the list of slices and the caps over all of them.
	 *
	 * @param mixed $value The `shapes` value.
	 *
	 * @throws ShaclConfigurationException When it is not a list of valid slices or exceeds a cap.
	 *
	 * @return void
	 */
	private function shapes(mixed $value): void {
		if (is_array($value) === false || array_is_list($value) === false) {
			throw $this->invalid(key: 'shapes', message: 'shacl.shapes must be a list of slices.');
		}

		if (count($value) > self::MAX_SLICES) {
			throw $this->tooLarge(
				message: 'A schema carries at most '.self::MAX_SLICES.' shapes slices; attach a smaller shapes file.',
				detail: ['slices' => count($value)]
			);
		}

		$total = 0;
		foreach ($value as $index => $slice) {
			$total += $this->slice(value: $slice, path: 'shapes.'.$index);
		}

		if ($total > self::SCHEMA_BYTES) {
			throw $this->tooLarge(
				message: 'All shapes slices of a schema together are at most 1 MiB; attach a smaller shapes file.',
				detail: ['bytes' => $total]
			);
		}
	}//end shapes()

	/**
	 * Check one slice.
	 *
	 * @param mixed  $value The slice.
	 * @param string $path  Where it is, such as `shapes.0`.
	 *
	 * @throws ShaclConfigurationException When a key is missing or unknown, a value is wrong or the body is too large.
	 *
	 * @return integer The size of its body in bytes.
	 */
	private function slice(mixed $value, string $path): int {
		$slice = $this->map(value: $value, key: $path);
		$this->exactKeys(map: $slice, keys: self::SLICE_KEYS, path: $path);

		foreach (['uuid', 'title', 'body'] as $key) {
			$this->text(value: $slice[$key], path: $path.'.'.$key);
		}

		$this->oneOf(value: $slice['format'], allowed: self::FORMATS, path: $path.'.format');
		// The cap comes before the parse, so an oversized body is never parsed.
		$bytes = strlen($slice['body']);
		if ($bytes > self::SLICE_BYTES) {
			throw $this->tooLarge(message: 'A shapes slice is at most 256 KiB; attach a smaller shapes file.', detail: ['key' => $path, 'bytes' => $bytes]);
		}

		$this->bodies?->refuseUnparseable(body: $slice['body'], format: $slice['format'], key: $path);
		if (is_string($slice['sha256']) === false || preg_match('/^[0-9a-f]{64}$/', $slice['sha256']) !== 1) {
			throw $this->invalid(key: $path.'.sha256', message: $path.'.sha256 must be a sha256 in lower-case hex.');
		}

		if (is_int($slice['shapeCount']) === false || $slice['shapeCount'] < 0) {
			throw $this->invalid(key: $path.'.shapeCount', message: $path.'.shapeCount must be a whole number of zero or more.');
		}

		$this->iris(value: $slice['targetIris'], path: $path.'.targetIris');
		$this->source(value: $slice['source'], path: $path.'.source');

		return $bytes;
	}//end slice()

	/**
	 * Check a slice's `source`: known keys only, a known kind.
	 *
	 * @param mixed  $value The source.
	 * @param string $path  Where it is.
	 *
	 * @throws ShaclConfigurationException When it is not a map, has an unknown key or no known kind.
	 *
	 * @return void
	 */
	private function source(mixed $value, string $path): void {
		$source = $this->map(value: $value, key: $path);
		foreach (array_keys($source) as $key) {
			if (in_array($key, self::SOURCE_KEYS, true) === false) {
				throw $this->invalid(key: $path.'.'.$key, message: 'A shapes source has no key "'.$key.'".');
			}
		}

		$this->oneOf(value: ($source['kind'] ?? null), allowed: self::SOURCE_KINDS, path: $path.'.kind');
	}//end source()

	/**
	 * Check a list of IRIs.
	 *
	 * @param mixed  $value The list.
	 * @param string $path  Where it is.
	 *
	 * @throws ShaclConfigurationException When it is not a list of non-empty strings.
	 *
	 * @return void
	 */
	private function iris(mixed $value, string $path): void {
		if (is_array($value) === false || array_is_list($value) === false) {
			throw $this->invalid(key: $path, message: $path.' must be a list of IRIs.');
		}

		foreach ($value as $iri) {
			$this->text(value: $iri, path: $path);
		}
	}//end iris()

	/**
	 * Check that a map has exactly the given keys.
	 *
	 * @param array<string, mixed> $map  The map.
	 * @param array<int, string>   $keys The keys it must have.
	 * @param string               $path Where it is.
	 *
	 * @throws ShaclConfigurationException Naming the first unknown or missing key.
	 *
	 * @return void
	 */
	private function exactKeys(array $map, array $keys, string $path): void {
		foreach (array_keys($map) as $key) {
			if (in_array($key, $keys, true) === false) {
				throw $this->invalid(key: $path.'.'.$key, message: 'A shapes slice has no key "'.$key.'".');
			}
		}

		foreach ($keys as $key) {
			if (array_key_exists($key, $map) === false) {
				throw $this->invalid(key: $path.'.'.$key, message: 'A shapes slice needs "'.$key.'".');
			}
		}
	}//end exactKeys()

	/**
	 * Check that a value is one of the allowed strings.
	 *
	 * @param mixed              $value   The value.
	 * @param array<int, string> $allowed The values allowed.
	 * @param string             $path    Where it is.
	 *
	 * @throws ShaclConfigurationException When it is not.
	 *
	 * @return void
	 */
	private function oneOf(mixed $value, array $allowed, string $path): void {
		if (in_array($value, $allowed, true) === false) {
			throw $this->invalid(key: $path, message: $path.' must be one of: '.implode(', ', $allowed).'.');
		}
	}//end oneOf()

	/**
	 * Check that a value is a non-empty string.
	 *
	 * @param mixed  $value The value.
	 * @param string $path  Where it is.
	 *
	 * @throws ShaclConfigurationException When it is not.
	 *
	 * @return void
	 */
	private function text(mixed $value, string $path): void {
		if (is_string($value) === false || $value === '') {
			throw $this->invalid(key: $path, message: $path.' must be a non-empty string.');
		}
	}//end text()

	/**
	 * A value as a string-keyed map.
	 *
	 * @param mixed  $value The value.
	 * @param string $key   Where it is.
	 *
	 * @throws ShaclConfigurationException When it is not a map.
	 *
	 * @return array<string, mixed> The map.
	 */
	private function map(mixed $value, string $key): array {
		if (is_array($value) === false || ($value !== [] && array_is_list($value) === true)) {
			throw $this->invalid(key: $key, message: $key.' must be an object.');
		}

		return $value;
	}//end map()

	/**
	 * The shacl_config_invalid refusal.
	 *
	 * @param string $key     The key at fault.
	 * @param string $message What is wrong.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function invalid(string $key, string $message): ShaclConfigurationException {
		return new ShaclConfigurationException(errorCode: 'shacl_config_invalid', message: $message, detail: ['key' => $key]);
	}//end invalid()

	/**
	 * The shapes_too_large refusal.
	 *
	 * @param string               $message What is too large, and the advice.
	 * @param array<string, mixed> $detail  The sizes.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function tooLarge(string $message, array $detail): ShaclConfigurationException {
		return new ShaclConfigurationException(errorCode: 'shapes_too_large', message: $message, detail: $detail);
	}//end tooLarge()
}//end class
