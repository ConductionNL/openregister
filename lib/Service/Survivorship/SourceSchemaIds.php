<?php

/**
 * OpenRegister SourceSchemaIds
 *
 * Resolves the source-schema reference of a reverse-FK survivorship link
 * (slug, uuid or id) to its numeric schema id, inside the source register
 * first when there is one. Successful lookups are memoised across requests;
 * a lookup that throws (a slug resolved inside a save transaction) answers ''
 * and is not cached. Split out of {@see SourceRecordResolver} so the
 * resolver keeps only the source-record reading.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Survivorship
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Survivorship;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Throwable;

/**
 * Source-schema reference to numeric schema id, memoised.
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
 */
final class SourceSchemaIds {

	/**
	 * Cross-request cache of source-schema reference (slug/uuid) => numeric
	 * schema id. A reference resolved inside a source register is keyed by that
	 * register too: one slug names a different schema in each register. Populated only from successful resolutions (a mid-save slug
	 * lookup that throws never poisons it). Lets the reverse-FK query pass a
	 * numeric schema id — which `ObjectService::setSchema()` resolves via its
	 * cached numeric path — instead of a slug, whose DB lookup throws when it
	 * runs inside a save transaction (the recompute-on-save listener).
	 *
	 * @var array<string, string>
	 */
	private static array $schemaIdCache = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface        $schemaMapper   Schema lookup.
	 * @param RegisterMapperInterface|null $registerMapper Reads the source register, so a slug resolves inside it; absent, globally.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ?RegisterMapperInterface $registerMapper = null,
	) {
	}//end __construct()

	/**
	 * Resolve a schema reference (slug/uuid/id) to its numeric id, memoising
	 * successful resolutions across requests. A lookup that throws (e.g. a slug
	 * resolved inside a save transaction) returns '' and is NOT cached, so a
	 * later clean-context call can still populate it.
	 *
	 * @param string $ref      Schema reference.
	 * @param string $register The source register ref, or '' for none.
	 *
	 * @return string Numeric schema id, or '' when unresolved.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	public function resolve(string $ref, string $register = ''): string {
		if ($ref === '') {
			return '';
		}

		if (is_numeric($ref) === true) {
			return $ref;
		}

		$key = self::cacheKey(ref: $ref, register: $register);
		if (array_key_exists($key, self::$schemaIdCache) === true) {
			return self::$schemaIdCache[$key];
		}

		return $this->lookupSchemaId(ref: $ref, register: $register);
	}//end resolve()

	/**
	 * Look a non-numeric schema reference up, caching the id only on success.
	 *
	 * @param string $ref      Schema reference (slug/uuid).
	 * @param string $register The source register ref, or '' for none.
	 *
	 * @return string Numeric schema id, or '' when the lookup throws.
	 *
	 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#2.1
	 */
	private function lookupSchemaId(string $ref, string $register = ''): string {
		try {
			$schema = $this->findSchema(ref: $ref, register: $register);
			$id     = (string)$schema->getId();
		} catch (Throwable) {
			return '';
		}

		if ($id !== '') {
			self::$schemaIdCache[self::cacheKey(ref: $ref, register: $register)] = $id;
		}

		return $id;
	}//end lookupSchemaId()

	/**
	 * The schema a reference names, inside the source register first when there is one.
	 *
	 * @param string $ref      Schema reference (slug/uuid).
	 * @param string $register The source register ref, or '' for none.
	 *
	 * @return Schema The schema.
	 *
	 * @throws Throwable When no schema answers.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function findSchema(string $ref, string $register): Schema {
		if ($register === '') {
			return $this->schemaMapper->find($ref, _rbac: false, _multitenancy: false);
		}

		return (new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper))
			->find(schemaRef: $ref, register: $register, _rbac: false, _multitenancy: false);
	}//end findSchema()

	/**
	 * The memo key: the bare reference without a register, register and reference with one.
	 *
	 * @param string $ref      Schema reference.
	 * @param string $register The source register ref, or ''.
	 *
	 * @return string The key.
	 */
	private static function cacheKey(string $ref, string $register): string {
		if ($register === '') {
			return $ref;
		}

		return $register."\0".$ref;
	}//end cacheKey()
}//end class
