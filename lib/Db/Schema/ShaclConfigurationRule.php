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
		$block = (new ShaclValuePath(path: self::KEY))->map(value: $value);
		foreach ($block as $key => $entry) {
			$this->entry(at: new ShaclValuePath(path: (string) $key), value: $entry);
		}

		return $block;
	}//end validate()

	/**
	 * Check one key of the block.
	 *
	 * @param ShaclValuePath $at    The key.
	 * @param mixed          $value Its value.
	 *
	 * @throws ShaclConfigurationException When the key is unknown or its value is not allowed.
	 *
	 * @return void
	 */
	private function entry(ShaclValuePath $at, mixed $value): void {
		if ($at->path === 'shapes') {
			$this->shapes(value: $value);
			return;
		}

		if (array_key_exists($at->path, self::SCALARS) === false) {
			throw $at->invalid(message: 'The shacl block has no key "'.$at->path.'".');
		}

		if (in_array($value, self::SCALARS[$at->path], true) === false) {
			$allowed = implode(', ', array_map('json_encode', self::SCALARS[$at->path]));
			throw $at->invalid(message: 'shacl.'.$at->path.' must be one of: '.$allowed.'.');
		}
	}//end entry()

	/**
	 * Check the slices and the caps on their number and total size.
	 *
	 * @param mixed $value The `shapes` value.
	 *
	 * @throws ShaclConfigurationException When it is not a list, a slice is wrong or a cap is exceeded.
	 *
	 * @return void
	 */
	private function shapes(mixed $value): void {
		if (is_array($value) === false || array_is_list($value) === false) {
			throw (new ShaclValuePath(path: 'shapes'))->invalid(message: 'shacl.shapes must be a list of slices.');
		}

		if (count($value) > self::MAX_SLICES) {
			$message = 'A schema carries at most '.self::MAX_SLICES.' shapes slices; attach a smaller shapes file.';
			throw $this->tooLarge(message: $message, detail: ['slices' => count($value)]);
		}

		$total = $this->totalBytes(slices: $value);
		if ($total > self::SCHEMA_BYTES) {
			$message = 'All shapes slices of a schema together are at most 1 MiB; attach a smaller shapes file.';
			throw $this->tooLarge(message: $message, detail: ['bytes' => $total]);
		}
	}//end shapes()

	/**
	 * Check every slice, and add up their body sizes.
	 *
	 * @param list<mixed> $slices The slices.
	 *
	 * @throws ShaclConfigurationException When a slice is wrong.
	 *
	 * @return integer The total size of their bodies in bytes.
	 */
	private function totalBytes(array $slices): int {
		$total = 0;
		foreach ($slices as $index => $slice) {
			$total += $this->slice(value: $slice, at: new ShaclValuePath(path: 'shapes.'.$index));
		}

		return $total;
	}//end totalBytes()

	/**
	 * Check one slice.
	 *
	 * @param mixed          $value The slice.
	 * @param ShaclValuePath $at    Where it is, such as `shapes.0`.
	 *
	 * @throws ShaclConfigurationException When a key is missing or unknown, a value is wrong or the body is too large.
	 *
	 * @return integer The size of its body in bytes.
	 */
	private function slice(mixed $value, ShaclValuePath $at): int {
		$slice = $at->map(value: $value);
		$at->exactKeys(map: $slice, keys: self::SLICE_KEYS);
		foreach (['uuid', 'title', 'body'] as $key) {
			$at->at(key: $key)->text(value: $slice[$key]);
		}

		$bytes = $this->body(slice: $slice, at: $at);
		$this->counts(slice: $slice, at: $at);
		$this->iris(value: $slice['targetIris'], at: $at->at(key: 'targetIris'));
		$this->source(value: $slice['source'], at: $at->at(key: 'source'));

		return $bytes;
	}//end slice()

	/**
	 * Check a slice's format, size and body; the size cap comes first, so an oversized body is never parsed.
	 *
	 * @param array<string, mixed> $slice The slice.
	 * @param ShaclValuePath       $at    Where it is.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid, shapes_too_large or shapes_parse_failed.
	 *
	 * @return integer The size of the body in bytes.
	 */
	private function body(array $slice, ShaclValuePath $at): int {
		$at->at(key: 'format')->oneOf(value: $slice['format'], allowed: self::FORMATS);
		$bytes = strlen($slice['body']);
		if ($bytes > self::SLICE_BYTES) {
			$message = 'A shapes slice is at most 256 KiB; attach a smaller shapes file.';
			throw $this->tooLarge(message: $message, detail: ['key' => $at->path, 'bytes' => $bytes]);
		}

		$this->bodies?->refuseUnparseable(slice: $slice, key: $at->path);

		return $bytes;
	}//end body()

	/**
	 * Check a slice's sha256 and shape count.
	 *
	 * @param array<string, mixed> $slice The slice.
	 * @param ShaclValuePath       $at    Where it is.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid.
	 *
	 * @return void
	 */
	private function counts(array $slice, ShaclValuePath $at): void {
		if (is_string($slice['sha256']) === false || preg_match('/^[0-9a-f]{64}$/', $slice['sha256']) !== 1) {
			throw $at->at(key: 'sha256')->invalid(message: $at->path.'.sha256 must be a sha256 in lower-case hex.');
		}

		if (is_int($slice['shapeCount']) === false || $slice['shapeCount'] < 0) {
			throw $at->at(key: 'shapeCount')->invalid(message: $at->path.'.shapeCount must be a whole number of zero or more.');
		}
	}//end counts()

	/**
	 * Check a slice's source: only known keys, and a known kind.
	 *
	 * @param mixed          $value The source.
	 * @param ShaclValuePath $at    Where it is.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid.
	 *
	 * @return void
	 */
	private function source(mixed $value, ShaclValuePath $at): void {
		$source  = $at->map(value: $value);
		$unknown = array_values(array_diff(array_keys($source), self::SOURCE_KEYS));
		if ($unknown !== []) {
			throw $at->at(key: (string) $unknown[0])->invalid(message: 'A shapes source has no key "'.$unknown[0].'".');
		}

		$at->at(key: 'kind')->oneOf(value: ($source['kind'] ?? null), allowed: self::SOURCE_KINDS);
	}//end source()

	/**
	 * Check a list of IRIs.
	 *
	 * @param mixed          $value The list.
	 * @param ShaclValuePath $at    Where it is.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid.
	 *
	 * @return void
	 */
	private function iris(mixed $value, ShaclValuePath $at): void {
		if (is_array($value) === false || array_is_list($value) === false) {
			throw $at->invalid(message: $at->path.' must be a list of IRIs.');
		}

		foreach ($value as $iri) {
			$at->text(value: $iri);
		}
	}//end iris()

	/**
	 * A shapes_too_large refusal.
	 *
	 * @param string               $message What is too large, for a person.
	 * @param array<string, mixed> $detail  The sizes.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	private function tooLarge(string $message, array $detail): ShaclConfigurationException {
		return new ShaclConfigurationException(errorCode: 'shapes_too_large', why: ['message' => $message, 'detail' => $detail]);
	}//end tooLarge()
}//end class
