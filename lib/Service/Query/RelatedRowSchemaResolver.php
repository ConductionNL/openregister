<?php

/**
 * Finds the schemas and registers a related-row filter names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Psr\Log\LoggerInterface;

/**
 * Resolves the schema and register a related-row block names.
 *
 * A name that answers more than one schema is refused rather than guessed: picking
 * the first would silently filter against whichever happened to be created first.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowSchemaResolver {

	/**
	 * The lookups.
	 *
	 * @param RelatedRowLookups $lookups The schema and register mappers.
	 * @param LoggerInterface   $logger  The logger.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find a schema by reference inside a register, then by slug or id, then by uuid.
	 *
	 * @param string        $name     The schema reference.
	 * @param Register|null $register The register to look in first, if any.
	 *
	 * @return Schema|null Null when nothing answers the name.
	 */
	public function findSchema(string $name, Register|null $register = null): Schema|null {
		$scoped = (new SchemaRefInRegister(schemas: $this->lookups->schemaMapper))->findInRegister(schemaRef: $name, register: $register);
		if ($scoped !== null) {
			return $scoped;
		}

		try {
			return $this->resolveSchema(name: $name);
		} catch (InvalidArgumentException $e) {
			// Not a single slug or a numeric id: try it as a uuid below.
		}

		try {
			return $this->lookups->schemaMapper->find(id: $name);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * Resolve the schema a block names, by slug or numeric id.
	 *
	 * @param string $name The schema slug or id.
	 *
	 * @return Schema
	 *
	 * @throws InvalidArgumentException When it cannot be resolved.
	 */
	public function resolveSchema(string $name): Schema {
		$schema = ($this->schemaOfSlug(name: $name) ?? $this->schemaOfId(name: $name));
		if ($schema !== null) {
			return $schema;
		}

		throw new InvalidArgumentException(
			sprintf('There is no schema called \'%s\' to filter related rows on.', $name)
		);
	}//end resolveSchema()

	/**
	 * The register a filter's related rows live in: the one its property names, else the queried one.
	 *
	 * @param Register         $current The register being queried.
	 * @param RelatedRowFilter $filter  The filter.
	 *
	 * @return Register
	 *
	 * @throws InvalidArgumentException When the named register cannot be found.
	 */
	public function registerFor(Register $current, RelatedRowFilter $filter): Register {
		$named = $filter->register;
		if ($named === null || $named === (string)$current->getId()) {
			return $current;
		}

		$register = $this->namedRegister(named: $named);
		if ($register !== null) {
			return $register;
		}

		throw new InvalidArgumentException(
			sprintf('The register \'%s\' that property \'%s\' references cannot be found.', $named, $filter->foreignKey)
		);
	}//end registerFor()

	/**
	 * The register a reference property names, by the mapper or, without one, by its numeric id.
	 *
	 * @param string $named The register id, uuid or slug.
	 *
	 * @return Register|null
	 */
	private function namedRegister(string $named): ?Register {
		$mapper = $this->lookups->registerMapper;
		if ($mapper === null) {
			return self::registerOfId(id: $named);
		}

		try {
			return $mapper->find(id: $named);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] The register a reference property names was not found',
				context: ['register' => $named, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end namedRegister()

	/**
	 * A register entity carrying only a numeric id.
	 *
	 * @param string $id The id.
	 *
	 * @return Register|null Null when the id is not numeric.
	 */
	private static function registerOfId(string $id): ?Register {
		if (ctype_digit($id) === false) {
			return null;
		}

		$register = new Register();
		$register->setId((int)$id);
		return $register;
	}//end registerOfId()

	/**
	 * The one schema with this slug.
	 *
	 * @param string $name The slug.
	 *
	 * @return Schema|null
	 *
	 * @throws InvalidArgumentException When more than one schema answers the slug.
	 */
	private function schemaOfSlug(string $name): ?Schema {
		$bySlug = $this->lookups->schemaMapper->findBySlug(slug: $name, query: new ListQuery(limit: 2));
		if (count($bySlug) > 1) {
			throw new InvalidArgumentException(
				sprintf('More than one schema is called \'%s\', so the related-row filter is ambiguous.', $name)
			);
		}

		return ($bySlug[0] ?? null);
	}//end schemaOfSlug()

	/**
	 * The schema with this numeric id.
	 *
	 * @param string $name The id.
	 *
	 * @return Schema|null
	 */
	private function schemaOfId(string $name): ?Schema {
		if (ctype_digit($name) === false) {
			return null;
		}

		try {
			return $this->lookups->schemaMapper->find(id: (int)$name);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] No schema with that id',
				context: ['name' => $name, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end schemaOfId()
}//end class
