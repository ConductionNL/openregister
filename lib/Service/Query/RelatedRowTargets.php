<?php

/**
 * Finds the schema and register a related-row filter points at.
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
use Throwable;

/**
 * Resolves the schema and register names a `_related` or `_ref` filter carries.
 *
 * A name nobody can resolve ends the query with an InvalidArgumentException,
 * which the applier turns into a refusal: skipping it would widen the answer.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowTargets {

	/**
	 * The lookups and the logger.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param LoggerInterface   $logger  The logger.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register the related rows live in: the one the filter names, else the outer one.
	 *
	 * @param Register         $outer  The register of the outer query.
	 * @param RelatedRowFilter $filter The filter.
	 *
	 * @return Register
	 *
	 * @throws InvalidArgumentException When the named register cannot be found.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function registerFor(Register $outer, RelatedRowFilter $filter): Register {
		$named = $filter->register;
		if ($named === null || $named === (string)$outer->getId()) {
			return $outer;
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
	 * A register by id or uuid; without a register mapper, a numeric id stands for itself.
	 *
	 * @param string $named The register id or uuid.
	 *
	 * @return Register|null Null when it cannot be found.
	 */
	private function namedRegister(string $named): ?Register {
		$mapper = $this->lookups->registerMapper;
		if ($mapper === null) {
			return self::registerOfId(id: $named);
		}

		try {
			return $mapper->find(id: $named);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] The register a reference property names was not found',
				context: ['register' => $named, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end namedRegister()

	/**
	 * A register that carries only a numeric id.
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
	 * A schema by reference within a register, slug, id or uuid; null when none answers.
	 *
	 * @param string        $name     The schema reference.
	 * @param Register|null $register The register to look in first.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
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
		} catch (Throwable $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * A schema by slug or numeric id.
	 *
	 * @param string $name The slug or id.
	 *
	 * @return Schema
	 *
	 * @throws InvalidArgumentException When no schema, or more than one, answers the name.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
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
	 * The one schema with this slug.
	 *
	 * @param string $name The slug.
	 *
	 * @return Schema|null Null when none has it.
	 *
	 * @throws InvalidArgumentException When more than one has it.
	 */
	private function schemaOfSlug(string $name): ?Schema {
		$bySlug = $this->lookups->schemaMapper->findBySlug(slug: $name, query: new ListQuery(limit: 2));
		if (count($bySlug) > 1) {
			// Two schemas answering one slug is ambiguous, and picking the first
			// would silently filter against whichever happened to be created
			// first.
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
	 * @return Schema|null Null when the name is not numeric or no schema has it.
	 */
	private function schemaOfId(string $name): ?Schema {
		if (ctype_digit($name) === false) {
			return null;
		}

		try {
			return $this->lookups->schemaMapper->find(id: (int)$name);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] No schema with that id',
				context: ['name' => $name, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end schemaOfId()
}//end class
