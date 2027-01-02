<?php

/**
 * The register and schema a related-row filter names.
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
 * The register and schema a related-row filter names, looked up or refused.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowNames {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowLookups $lookups The schema and register lookups.
	 * @param LoggerInterface   $logger  The logger.
	 */
	public function __construct(
		private readonly RelatedRowLookups $lookups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register a filter's related schema is read in: the one it names, else the queried one.
	 *
	 * 🔴 A REGISTER THAT CANNOT BE FOUND IS REFUSED, NOT REPLACED BY THE QUERIED
	 * ONE. Reading the queried register instead would look the referenced
	 * schema up in a table it does not live in and answer "nothing matches" to
	 * a question that was never asked.
	 *
	 * @param Register         $queried The register the query runs in.
	 * @param RelatedRowFilter $filter  The filter.
	 *
	 * @return Register The register.
	 *
	 * @throws InvalidArgumentException When the named register cannot be found.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function registerFor(Register $queried, RelatedRowFilter $filter): Register {
		$named = $filter->register;
		if ($named === null || $named === (string)$queried->getId()) {
			return $queried;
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
	 * The register a reference property names, or null when it cannot be found.
	 *
	 * @param string $named The register's id, uuid or slug.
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
	 * A register standing for a numeric id when there is no mapper to look it up, or null for any other name.
	 *
	 * @param string $id The name.
	 *
	 * @return Register|null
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
	 * The schema a reference property's `$ref` names (slug, id or uuid), or null when none.
	 *
	 * A slug is looked up among the register's own schemas first: slugs are
	 * unique within a register, not across the instance, so the register the
	 * query runs in answers before the instance-wide lookup does.
	 *
	 * @param string        $name     The identifier.
	 * @param Register|null $register The register the query runs in.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function findSchema(string $name, ?Register $register = null): ?Schema {
		$scoped = (new SchemaRefInRegister(schemas: $this->lookups->schemaMapper))->findInRegister(schemaRef: $name, register: $register);

		return ($scoped ?? $this->schemaOfAnyId(name: $name));
	}//end findSchema()

	/**
	 * The schema a slug, numeric id or uuid names instance-wide, or null when none.
	 *
	 * @param string $name The identifier.
	 *
	 * @return Schema|null
	 */
	private function schemaOfAnyId(string $name): ?Schema {
		try {
			return $this->resolveSchema(name: $name);
		} catch (InvalidArgumentException $e) {
			// Not a single slug or a numeric id: try it as a uuid below.
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->lookups->schemaMapper->find(id: $name, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaOfAnyId()

	/**
	 * Resolve the schema a block names, or refuse the whole query.
	 *
	 * 🔑 A SCHEMA NOBODY CAN NAME IS A REFUSAL, NOT A SKIP. Dropping the block
	 * would answer the unfiltered set to a narrow question, which is the exact
	 * failure `RelatedRowFilterParser` was shaped against; making the lookup
	 * lenient here would reintroduce it one layer down.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema The schema.
	 *
	 * @throws InvalidArgumentException When it cannot be resolved.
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
	 * The one schema a slug names, or null when none does.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema|null
	 *
	 * @throws InvalidArgumentException When more than one schema answers the slug.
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
	 * The schema a numeric name is the id of, or null when the name is no id or no schema has it.
	 *
	 * @param string $name The schema slug or id from the filter.
	 *
	 * @return Schema|null
	 */
	private function schemaOfId(string $name): ?Schema {
		if (ctype_digit($name) === false) {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->lookups->schemaMapper->find(id: (int)$name, _rbac: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				message: '[RelatedRowQueryApplier] No schema with that id',
				context: ['name' => $name, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end schemaOfId()
}//end class
