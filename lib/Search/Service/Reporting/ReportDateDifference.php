<?php

/**
 * ReportDateDifference — the DATEDIFF of a calculated report metric.
 *
 * The average, over a section's objects, of one date minus another: the
 * average handling time `DATEDIFF(@self.updated, @self.created, 'days')`.
 * The aggregation runner answers one number per column and cannot subtract
 * two columns per object, so the objects are read through the object search
 * (RBAC and multi-tenancy on, as the list reads them), 500 at a time in UUID
 * order, and the differences are averaged here. A date property the caller
 * may not read refuses the metric, as an aggregation over it is refused; an
 * object missing either date does not count. Above 50,000 objects the metric
 * is refused rather than computed over a part.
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
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Throwable;

/**
 * Averages a per-object date difference with the caller's rights.
 *
 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportDateDifference {
	/**
	 * The most objects one DATEDIFF reads.
	 */
	public const ROW_CAP = 50000;

	/**
	 * The objects read per page.
	 */
	private const PAGE = 500;

	/**
	 * The metadata names a section filter or a DATEDIFF field may use without `@self.`.
	 *
	 * @var list<string>
	 */
	private const METADATA = ['created', 'updated', 'owner', 'organisation', 'uuid'];

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface      $registers    Finds the section's register.
	 * @param SchemaMapperInterface        $schemas      Finds the section's schema.
	 * @param ObjectOperationsInterface    $objects      Runs the search with the caller's rights.
	 * @param PermissionHandlerInterface   $permissions  The schema-level read check.
	 * @param PropertyRbacHandlerInterface $propertyRbac Whether the caller may read a date property.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly ObjectOperationsInterface $objects,
		private readonly PermissionHandlerInterface $permissions,
		private readonly PropertyRbacHandlerInterface $propertyRbac,
	) {
	}//end __construct()

	/**
	 * The average of `later - earlier` over the section's objects, in the unit; null when no object has both.
	 *
	 * @param ReportSectionSource                                $source Where the section counts.
	 * @param array<string, mixed>                               $filter The section filter, narrowed to the period.
	 * @param array{later: string, earlier: string, unit: string} $dates  The two fields and the unit.
	 *
	 * @return float|null
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema or a date property.
	 * @throws InvalidArgumentException When the unit is unknown, the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function average(ReportSectionSource $source, array $filter, array $dates): ?float {
		$unitSeconds = (ReportMetricExpression::DATEDIFF_UNITS[$dates['unit']] ?? null);
		if ($unitSeconds === null) {
			throw new InvalidArgumentException('Unknown DATEDIFF unit "'.$dates['unit'].'"');
		}

		$register = $this->registers->find($source->register);
		$schema = (new SchemaRefInRegister(schemas: $this->schemas, registers: $this->registers))
			->find(schemaRef: $source->schema, register: $register);
		$this->assertReadable(schema: $schema, fields: [$dates['later'], $dates['earlier']]);

		$this->objects->setRegister($register);
		$this->objects->setSchema($schema);
		$params = self::searchParams(filter: $filter);

		$sum = 0.0;
		$count = 0;
		$offset = 0;
		do {
			$query = $this->objects->buildSearchQuery(
				requestParams: $params + ['_limit' => self::PAGE, '_offset' => $offset, '_order' => ['@self.uuid' => 'ASC']],
				register: $register->getId(),
				schema: $schema->getId()
			);
			$page = $this->objects->searchObjectsPaginated(query: $query, _rbac: true, _multitenancy: true);
			$total = (int)($page['total'] ?? 0);
			if ($total > self::ROW_CAP) {
				throw new InvalidArgumentException(
					sprintf('DATEDIFF reads at most %d objects and %d match; narrow the period or the filter', self::ROW_CAP, $total)
				);
			}

			$rows = ($page['results'] ?? []);
			foreach ($rows as $row) {
				$seconds = self::difference(row: $row, later: $dates['later'], earlier: $dates['earlier']);
				if ($seconds !== null) {
					$sum += $seconds;
					$count++;
				}
			}

			$offset += self::PAGE;
		} while (count($rows) === self::PAGE && $offset < $total);

		if ($count === 0) {
			return null;
		}

		return ($sum / $count / $unitSeconds);
	}//end average()

	/**
	 * The section filter in the object search's spelling: metadata under `@self`.
	 *
	 * @param array<string, mixed> $filter The filter, metadata as `_created` or `@self.created`.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When one date field has both an exact value and a range.
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function searchParams(array $filter): array {
		$params = [];
		foreach ($filter as $key => $value) {
			if (is_array($value) === true && array_key_exists('eq', $value) === true) {
				if (count($value) > 1) {
					throw new InvalidArgumentException('The filter on '.$key.' has an exact value and a range');
				}

				$value = $value['eq'];
			}

			$column = self::metadataColumn(name: (string)$key);
			if ($column === null) {
				$params[(string)$key] = $value;
				continue;
			}

			$params['@self'][$column] = $value;
		}

		return $params;
	}//end searchParams()

	/**
	 * Seconds from `earlier` to `later` on one object, or null when either is missing or unreadable.
	 *
	 * @param mixed  $row     The rendered object.
	 * @param string $later   The later date's field.
	 * @param string $earlier The earlier date's field.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/rapportage-bi-export/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function difference(mixed $row, string $later, string $earlier): ?float {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return null;
		}

		$to = self::moment(value: self::valueOf(row: $row, field: $later));
		$from = self::moment(value: self::valueOf(row: $row, field: $earlier));
		if ($to === null || $from === null) {
			return null;
		}

		return (float)($to->getTimestamp() - $from->getTimestamp());
	}//end difference()

	/**
	 * Refuse a schema or date property the caller may not read.
	 *
	 * @param Schema       $schema The schema.
	 * @param list<string> $fields The date fields.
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
			if (self::metadataColumn(name: $field) === null && $this->propertyRbac->couldReadProperty($schema, $field) === false) {
				throw new NotAuthorizedException(
					message: sprintf('This metric reads %s, which you may not read, so it cannot be computed for you.', $field)
				);
			}
		}
	}//end assertReadable()

	/**
	 * The `@self` column a name addresses, or null for a property.
	 *
	 * @param string $name `@self.created`, `_created` or a property name.
	 *
	 * @return string|null
	 */
	private static function metadataColumn(string $name): ?string {
		if (str_starts_with($name, '@self.') === true) {
			return substr($name, 6);
		}

		if (str_starts_with($name, '_') === true && in_array(substr($name, 1), self::METADATA, true) === true) {
			return substr($name, 1);
		}

		return null;
	}//end metadataColumn()

	/**
	 * A field's value on a rendered object.
	 *
	 * @param array<string, mixed> $row   The object.
	 * @param string               $field The field.
	 *
	 * @return mixed
	 */
	private static function valueOf(array $row, string $field): mixed {
		$column = self::metadataColumn(name: $field);
		if ($column !== null) {
			return ($row['@self'][$column] ?? null);
		}

		return ($row[$field] ?? null);
	}//end valueOf()

	/**
	 * A date value as a moment, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeInterface|null
	 */
	private static function moment(mixed $value): ?DateTimeInterface {
		if ($value instanceof DateTimeInterface) {
			return $value;
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end moment()
}//end class
