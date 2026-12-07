<?php

/**
 * ViewBoundIds - the register and schema ids a view's stored query names
 *
 * A view may store its registers and schemas by slug (an app that creates its
 * own views knows its slugs, not the ids an install gave them). MagicMapper
 * filters `@self.register` and `@self.schema` by id, so a slug reaching it
 * unresolved matches nothing: a public link on such a view served no rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Throwable;

/**
 * Resolves the slugs in a view's `registers` and `schemas` to ids.
 *
 * Ids pass through unchanged. A slug that resolves to nothing is kept as it is,
 * so the search stays bounded and matches nothing (fail closed), exactly as
 * before. A schema slug is not unique across apps, so when the view names
 * registers, a schema slug is looked up among those registers' schemas only.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class ViewBoundIds {
	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Looks a register up by id or slug.
	 * @param SchemaMapperInterface   $schemas   Looks a schema up by slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The view's stored query with its register and schema slugs read as ids.
	 *
	 * @param array<string, mixed> $viewQuery The view's stored query.
	 *
	 * @return array<string, mixed> The same query, `registers` and `schemas` as ids where they resolve.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function resolve(array $viewQuery): array {
		$registerSchemaIds = [];
		if (is_array($viewQuery['registers'] ?? null) === true) {
			$resolved = [];
			foreach ($viewQuery['registers'] as $register) {
				$resolved[] = $this->registerId(register: $register, schemaIds: $registerSchemaIds);
			}

			$viewQuery['registers'] = $resolved;
		}

		if (is_array($viewQuery['schemas'] ?? null) === true) {
			$resolved = [];
			foreach ($viewQuery['schemas'] as $schema) {
				$resolved[] = $this->schemaId(schema: $schema, registerSchemaIds: $registerSchemaIds);
			}

			$viewQuery['schemas'] = $resolved;
		}

		return $viewQuery;
	}//end resolve()

	/**
	 * One register entry as an id, collecting that register's schema ids.
	 *
	 * @param mixed             $register  The stored entry: an id or a slug.
	 * @param array<int,int>    $schemaIds Collects the schema ids of every register read here.
	 *
	 * @return mixed The id, or the entry unchanged when it is an id already or does not resolve.
	 */
	private function registerId(mixed $register, array &$schemaIds): mixed {
		if ($this->isSlug(value: $register) === false) {
			return $register;
		}

		try {
			$found = $this->registers->find(id: $register, _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return $register;
		}

		foreach (($found->getSchemas() ?? []) as $schemaId) {
			$schemaIds[] = (int) $schemaId;
		}

		return $found->getId();
	}//end registerId()

	/**
	 * One schema entry as an id.
	 *
	 * @param mixed             $schema            The stored entry: an id or a slug.
	 * @param array<int,int>    $registerSchemaIds The schema ids of the view's slug-named registers.
	 *
	 * @return mixed The id, or the entry unchanged when it is an id already or does not resolve to one schema.
	 */
	private function schemaId(mixed $schema, array $registerSchemaIds): mixed {
		if ($this->isSlug(value: $schema) === false) {
			return $schema;
		}

		if ($registerSchemaIds !== []) {
			$found = $this->schemas->findBySlugInIds(slug: $schema, schemaIds: $registerSchemaIds);
			if ($found === null) {
				return $schema;
			}

			return $found->getId();
		}

		$matches = ($this->schemas->findIdsBySlugs(slugs: [$schema])[strtolower($schema)] ?? []);
		if (count($matches) !== 1) {
			// None, or the slug is ambiguous across apps: keep the bound as it was.
			return $schema;
		}

		return (int) $matches[0];
	}//end schemaId()

	/**
	 * Whether a stored entry is a slug rather than an id.
	 *
	 * @param mixed $value The stored entry.
	 *
	 * @return bool True for a non-empty string that is not a number.
	 */
	private function isSlug(mixed $value): bool {
		return is_string($value) === true && $value !== '' && is_numeric($value) === false;
	}//end isSlug()
}//end class
