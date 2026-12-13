<?php

/**
 * ReportRowReader — the objects a report reads row by row, with the caller's rights.
 *
 * Some report figures cannot be one aggregation: a date difference per
 * object, or a Woo timeliness verdict that compares two dates. Those read the
 * objects themselves, through the object search with RBAC and multi-tenancy
 * on (as the list reads them), 500 at a time in UUID order. The schema must
 * be readable and so must every property the figure reads; otherwise the
 * figure is refused rather than computed without it. Above 50,000 matching
 * objects it is refused rather than computed over a part.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Throwable;

/**
 * Reads a register/schema's objects page by page with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
class ReportRowReader {
	/**
	 * The most objects one figure reads.
	 */
	public const ROW_CAP = 50000;

	/**
	 * The objects read per page.
	 */
	public const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface      $registers    Finds the register.
	 * @param SchemaMapperInterface        $schemas      Finds the schema.
	 * @param ObjectOperationsInterface    $objects      Runs the search with the caller's rights.
	 * @param SchemaPermissionCheckInterface $permissions  The schema-level read check.
	 * @param PropertyReadRulesInterface     $propertyRbac Whether the caller may read a property.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectOperationsInterface $objects,
		private readonly SchemaPermissionCheckInterface $permissions,
		private readonly PropertyReadRulesInterface $propertyRbac,
	) {
	}//end __construct()

	/**
	 * Resolve a register and schema by slug or id.
	 *
	 * @param string $registerRef The register's slug or id.
	 * @param string $schemaRef   The schema's slug or id; empty when the register has exactly one schema.
	 *
	 * @return array{0: Register, 1: Schema}
	 *
	 * @throws InvalidArgumentException When no schema is named and the register has none or several.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function pair(string $registerRef, string $schemaRef): array {
		$register = $this->registers->find($registerRef);
		if ($schemaRef === '') {
			$schemaRef = self::soleSchemaRef(register: $register);
		}

		$schema = (new SchemaRefInRegister(schemas: $this->schemas, registers: $this->registers))
			->find(schemaRef: $schemaRef, register: $register);

		return [$register, $schema];
	}//end pair()

	/**
	 * The id of a register's only schema, for a pair that names none.
	 *
	 * @param Register $register The register.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the register has none or several schemas.
	 */
	private static function soleSchemaRef(Register $register): string {
		$schemaIds = array_values($register->getSchemas());
		if (count($schemaIds) !== 1) {
			throw new InvalidArgumentException('Name the `schema`; this register has '.count($schemaIds).' schemas');
		}

		return (string)$schemaIds[0];
	}//end soleSchemaRef()

	/**
	 * The rendered objects matching a filter, page by page.
	 *
	 * @param Register             $register The register.
	 * @param Schema               $schema   The schema.
	 * @param array<string, mixed> $filter   The filter, metadata as `_created` or `@self.created`.
	 * @param list<string>         $fields   The fields the figure reads; each property must be readable.
	 *
	 * @return Generator<int, array<string, mixed>>
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema or one of the properties.
	 * @throws InvalidArgumentException When the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 *
	 * @SuppressWarnings(PHPMD.CountInLoopExpression) The counted list changes on every pass, so the count cannot be hoisted.
	 */
	public function rows(Register $register, Schema $schema, array $filter, array $fields): Generator {
		$this->assertReadable(schema: $schema, fields: $fields);
		$params = ReportRowFields::searchParams(filter: $filter);

		$offset = 0;
		do {
			$this->objects->setRegister($register);
			$this->objects->setSchema($schema);
			$query = $this->objects->buildSearchQuery(
				requestParams: $params + ['_limit' => self::PAGE, '_offset' => $offset, '_order' => ['@self.uuid' => 'ASC']],
				register: $register->getId(),
				schema: $schema->getId()
			);
			$page = $this->objects->searchObjectsPaginated(query: $query, _rbac: true, _multitenancy: true);
			$total = self::cappedTotal(page: $page);
			$rows = ($page['results'] ?? []);
			foreach (self::rowArrays(rows: $rows) as $row) {
				yield $row;
			}

			$offset += self::PAGE;
		} while (count($rows) === self::PAGE && $offset < $total);
	}//end rows()

	/**
	 * The number of objects a search page says match, refused above the cap.
	 *
	 * @param array<string, mixed> $page The search page.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When more objects match than one figure reads.
	 */
	private static function cappedTotal(array $page): int {
		$total = (int)($page['total'] ?? 0);
		if ($total > self::ROW_CAP) {
			throw new InvalidArgumentException(
				sprintf('This figure reads at most %d objects and %d match; narrow the period or the filter', self::ROW_CAP, $total)
			);
		}

		return $total;
	}//end cappedTotal()

	/**
	 * A page's results as arrays: serialisable objects rendered, anything else not an array dropped.
	 *
	 * @param iterable<mixed> $rows The page's results.
	 *
	 * @return Generator<int, array<string, mixed>>
	 */
	private static function rowArrays(iterable $rows): Generator {
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				yield $row;
			}
		}
	}//end rowArrays()

	/**
	 * Refuse a schema or property the caller may not read.
	 *
	 * @param Schema       $schema The schema.
	 * @param list<string> $fields The fields.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException
	 */
	private function assertReadable(Schema $schema, array $fields): void {
		try {
			$this->permissions->checkPermission($schema, 'read');
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new NotAuthorizedException(message: $e->getMessage());
		}

		foreach ($fields as $field) {
			if (ReportRowFields::metadataColumn(name: $field) === null && $this->propertyRbac->couldReadProperty($schema, $field) === false) {
				throw new NotAuthorizedException(
					message: sprintf('This figure reads %s, which you may not read, so it cannot be computed for you.', $field)
				);
			}
		}
	}//end assertReadable()
}//end class
