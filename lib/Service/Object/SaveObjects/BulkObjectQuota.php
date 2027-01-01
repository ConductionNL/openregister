<?php

/**
 * Enforces a schema's per-organisation object cap on a bulk save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/tenant-quotas/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObjects;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaRefusal;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The bulk counterpart of the single-object quota listener (task 4.1).
 *
 * A bulk save does not dispatch `ObjectCreatingEvent` per row, and the rows of
 * one batch are not stored yet while the batch is screened, so the listener's
 * one-count-per-create cannot hold the cap here. This counts each register,
 * schema and organisation once, then admits the batch's creates against that
 * count in order: the first rows up to the cap go through, the rest are
 * refused with `object-quota-exceeded`. A row that updates a stored object is
 * never counted, and a row in no organisation is not subject to the cap. A
 * count that cannot be made refuses that group's creates with
 * `object-quota-unchecked`, as the listener does.
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
 */
final class BulkObjectQuota {

	/**
	 * Constructor.
	 *
	 * @param ObjectQuotaInterface $quotas Reads the cap and counts the stored objects.
	 * @param LoggerInterface      $logger Logs a count that failed.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
	 */
	public function __construct(
		private readonly ObjectQuotaInterface $quotas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Split prepared rows into those within the cap and those refused.
	 *
	 * A row that is not counted has no tally, and a row without a tally is always admitted.
	 *
	 * @param array<int, array<string, mixed>> $rows        The prepared rows, `@self` stamped.
	 * @param array<string, bool>              $storedUuids Uuids of rows that update a stored object.
	 * @param Closure                          $schemaOf    Resolves a schema reference to a Schema.
	 * @param Closure                          $registerOf  Resolves a register reference to its integer id.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array{object: array<string, mixed>, error: string, code: string}>}
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
	 */
	public function screen(array $rows, array $storedUuids, Closure $schemaOf, Closure $registerOf): array {
		$tallies = $this->tallies(schemaOf: $schemaOf, registerOf: $registerOf);
		$passed  = [];
		$refused = [];
		foreach ($rows as $row) {
			$tally = $tallies->for(scope: self::scopeOf(row: $row, storedUuids: $storedUuids));
			if (self::admitted(tally: $tally) === true) {
				$passed[] = $row;
				continue;
			}
			$refused[] = self::refusal(row: $row, tally: $tally);
		}

		return [$passed, $refused];
	}//end screen()

	/**
	 * The tallies of one bulk save, opening each scope's tally with these resolvers.
	 *
	 * @param Closure $schemaOf   Resolves a schema reference to a Schema.
	 * @param Closure $registerOf Resolves a register reference to its integer id.
	 *
	 * @return BulkQuotaTallies The tallies, none opened yet.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
	 */
	private function tallies(Closure $schemaOf, Closure $registerOf): BulkQuotaTallies {
		return new BulkQuotaTallies(
			open: fn (array $scope): ?BulkQuotaTally => $this->open(
				scope: $scope,
				resolvers: ['schemaOf' => $schemaOf, 'registerOf' => $registerOf]
			)
		);
	}//end tallies()

	/**
	 * Whether a row is admitted under its scope's tally: always when the schema declares no cap.
	 *
	 * @param BulkQuotaTally|null $tally The scope's tally, null when uncapped.
	 *
	 * @return bool
	 */
	private static function admitted(?BulkQuotaTally $tally): bool {
		return $tally === null || $tally->admit() === true;
	}//end admitted()

	/**
	 * The register, schema and organisation a new row counts against; null when it is not counted.
	 *
	 * @param array<string, mixed> $row         The prepared row.
	 * @param array<string, bool>  $storedUuids Uuids of rows that update a stored object.
	 *
	 * @return array{register: string, schema: string, organisation: string}|null The scope.
	 */
	private static function scopeOf(array $row, array $storedUuids): ?array {
		$self = ($row['@self'] ?? []);
		if (is_array($self) === false || self::updatesStored(self: $self, storedUuids: $storedUuids) === true) {
			return null;
		}

		return self::scopeFrom(self: $self);
	}//end scopeOf()

	/**
	 * The register, schema and organisation a row's `@self` names; null when one is missing.
	 *
	 * @param array<string, mixed> $self The row's `@self`.
	 *
	 * @return array{register: string, schema: string, organisation: string}|null The scope.
	 */
	private static function scopeFrom(array $self): ?array {
		$scope = [
			'register'     => self::reference(value: ($self['register'] ?? null)),
			'schema'       => self::reference(value: ($self['schema'] ?? null)),
			'organisation' => self::reference(value: ($self['organisation'] ?? null)),
		];
		if (in_array('', $scope, true) === true) {
			return null;
		}

		return $scope;
	}//end scopeFrom()

	/**
	 * Whether a row's `@self` names a stored object, so the row is an update that is not counted.
	 *
	 * @param array<string, mixed> $self        The row's `@self`.
	 * @param array<string, bool>  $storedUuids Uuids of rows that update a stored object.
	 *
	 * @return bool
	 */
	private static function updatesStored(array $self, array $storedUuids): bool {
		$uuid = (string)($self['uuid'] ?? $self['id'] ?? '');
		return $uuid !== '' && isset($storedUuids[$uuid]) === true;
	}//end updatesStored()

	/**
	 * Read the cap and count one scope once; null when its schema declares no cap.
	 *
	 * @param array{register: string, schema: string, organisation: string} $scope     The scope.
	 * @param array{schemaOf: Closure, registerOf: Closure}                 $resolvers Resolve the schema and the register id.
	 *
	 * @return BulkQuotaTally|null The tally.
	 */
	private function open(array $scope, array $resolvers): ?BulkQuotaTally {
		$schema = $this->schemaFor(reference: $scope['schema'], schemaOf: $resolvers['schemaOf']);
		if ($schema === null) {
			return null;
		}

		$limit = $this->quotas->limitFor(schema: $schema);
		if ($limit === null) {
			return null;
		}

		$count = $this->counter(scope: $scope, schema: $schema, registerOf: $resolvers['registerOf']);
		$slug  = (string)$schema->getSlug();
		return new BulkQuotaTally(schemaRef: $scope['schema'], schemaSlug: $slug, limit: $limit, stored: $this->stored(scope: $scope, count: $count));
	}//end open()

	/**
	 * The schema a scope's schema reference names; null when it cannot be resolved.
	 *
	 * @param string  $reference The scope's schema reference.
	 * @param Closure $schemaOf  Resolves a schema reference to its Schema.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaFor(string $reference, Closure $schemaOf): ?Schema {
		try {
			$schema = $schemaOf($reference);
		} catch (Throwable $unknown) {
			// No schema, no quota to read: the save refuses an unknown schema itself.
			unset($unknown);
			return null;
		}

		if (($schema instanceof Schema) === false) {
			return null;
		}

		return $schema;
	}//end schemaFor()

	/**
	 * The count of one scope's stored objects, resolving the register id when it runs.
	 *
	 * @param array{register: string, schema: string, organisation: string} $scope      The scope.
	 * @param Schema                                                        $schema     The scope's schema.
	 * @param Closure                                                       $registerOf Resolves a register reference to its integer id.
	 *
	 * @return Closure(): int The count.
	 */
	private function counter(array $scope, Schema $schema, Closure $registerOf): Closure {
		return fn (): int => $this->quotas->count(
			registerId: (int)$registerOf($scope['register']),
			schema: $schema,
			organisationUuid: $scope['organisation']
		);
	}//end counter()

	/**
	 * The stored count of one scope; null when it could not be made.
	 *
	 * The register id is resolved inside the count, so a register that cannot be
	 * resolved fails the count and is logged like any other failed count.
	 *
	 * @param array{register: string, schema: string, organisation: string} $scope The scope.
	 * @param Closure(): int                                                $count Resolves the register id and counts the stored objects.
	 *
	 * @return int|null The count.
	 */
	private function stored(array $scope, Closure $count): ?int {
		try {
			return $count();
		} catch (Throwable $failure) {
			$this->logger->error(
				message: '[BulkObjectQuota] The quota count failed, refusing the bulk creates: ' . $failure->getMessage(),
				context: ['app' => 'openregister', 'schema' => $scope['schema'], 'organisation' => $scope['organisation']]
			);
			return null;
		}
	}//end stored()

	/**
	 * The refusal of one row.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param BulkQuotaTally       $tally Its scope's tally.
	 *
	 * @return array{object: array<string, mixed>, error: string, code: string}
	 */
	private static function refusal(array $row, BulkQuotaTally $tally): array {
		$refusal = new ObjectQuotaRefusal(schema: $tally->schemaRef);
		if ($tally->stored !== null) {
			$refusal = new ObjectQuotaRefusal(schema: $tally->schemaSlug, held: $tally->held(), limit: $tally->limit);
		}

		return [
			'object' => $row,
			'error'  => $refusal->message(),
			'code'   => $refusal->code(),
		];
	}//end refusal()

	/**
	 * A row's register, schema or organisation reference as text; '' when absent or not scalar.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string The text.
	 */
	private static function reference(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end reference()
}//end class
