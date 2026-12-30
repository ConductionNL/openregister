<?php

/**
 * OpenRegister TranslationTargets
 *
 * Resolves the schema and the register default language an object's translation projection needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use Throwable;

/**
 * The schema and the register of an object, looked up quietly.
 *
 * A missing reference or a failed lookup answers null (no schema) or the
 * fallback language, so the projection skips the object instead of failing.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationTargets {
	/**
	 * The language a register without a default language is projected in.
	 */
	public const FALLBACK_LANGUAGE = 'nl';

	/**
	 * Constructor.
	 *
	 * @param SchemaLookupInterface $lookup Resolves the register and the schema (the Core lookup port).
	 */
	public function __construct(
		private readonly SchemaLookupInterface $lookup,
	) {
	}//end __construct()

	/**
	 * The object's schema, or null when it names none or the lookup fails.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function schemaOf(ObjectEntity $object): ?Schema {
		$ref = $object->getSchema();
		if ($ref === null || $ref === '') {
			return null;
		}

		try {
			return $this->lookup->resolveSchema(schemaRef: $ref);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * The default language of the object's register, or the fallback when it has none or cannot be found.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string The language code.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function defaultLanguageOf(ObjectEntity $object): string {
		$ref = $object->getRegister();
		if ($ref === null || $ref === '') {
			return self::FALLBACK_LANGUAGE;
		}

		try {
			$register = $this->lookup->resolveRegister(registerRef: (string)$ref);
		} catch (Throwable $e) {
			return self::FALLBACK_LANGUAGE;
		}

		return $register->getDefaultLanguage();
	}//end defaultLanguageOf()
}//end class
