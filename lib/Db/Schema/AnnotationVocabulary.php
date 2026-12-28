<?php

/**
 * AnnotationVocabulary: the declared x-openregister-* annotation keys.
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

namespace OCA\OpenRegister\Db\Schema;


/**
 * The `x-openregister-*` keys a schema configuration keeps.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class AnnotationVocabulary {
	/**
	 * The data file: every declared key, with the reason it is kept where one is recorded.
	 *
	 * @var string
	 */
	private const DATA_FILE = __DIR__.'/annotation-vocabulary.json';

	/**
	 * The declared keys, read once per process.
	 *
	 * @var array<int, string>|null
	 */
	private static ?array $keys = null;

	/**
	 * Declared `x-openregister-*` annotation keys.
	 *
	 * Keys outside this set are dropped at save time so a typo
	 * (e.g. `x-openregister-lifecycl` instead of `…-lifecycle`) is
	 * caught early instead of silently round-tripping through the
	 * configuration column and having the corresponding listener
	 * never fire.
	 *
	 * PUBLIC because the import path needs it too: ImportHandler compares an
	 * incoming schema's annotations against the stored ones to decide whether
	 * a version-skipped import is really a no-op, and it must compare ONLY the
	 * keys that can actually persist. Comparing a key outside this vocabulary
	 * would make the comparison differ forever — the key is dropped on every
	 * save — and re-import the schema on every single settings load.
	 *
	 * The keys live in annotation-vocabulary.json beside this class, each with
	 * the reason it is kept: a key missing from the file is dropped in silence
	 * on save, the failure most of those reasons record.
	 *
	 * @return array<int, string> The declared keys, in file order.
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public static function keys(): array {
		if (self::$keys === null) {
			$reasons    = json_decode((string) file_get_contents(self::DATA_FILE), true, 4, JSON_THROW_ON_ERROR);
			self::$keys = array_map('strval', array_keys($reasons));
		}

		return self::$keys;
	}//end keys()

	/**
	 * Whether a key is an `x-openregister-*` annotation outside the vocabulary.
	 *
	 * @param string $key The configuration key.
	 *
	 * @return bool True for a key that is dropped and recorded on save.
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function isUnknownAnnotation(string $key): bool {
		return str_starts_with($key, 'x-openregister-') === true
			&& in_array($key, self::keys(), true) === false;
	}//end isUnknownAnnotation()
}//end class
