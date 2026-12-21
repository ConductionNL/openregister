<?php

/**
 * EntityEditAuditor: one audit row per schema or register create, update and delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Service\Rbac\AuditRowWriter;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Builds and writes the audit row of a schema or register edit.
 *
 * An update records each changed path with its old and new value: properties
 * per property and keyword, configuration and authorization per key. Values
 * the server derives (`updated`, `created`, `facets`) are skipped, so a save
 * that changed nothing writes nothing. A value longer than 2 KB is stored as
 * its sha256 and length, and a credential-named key is masked on both sides,
 * because the trail is append-only. A failed write is logged at ERROR and
 * never fails the edit, which has already been stored.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class EntityEditAuditor {

	/**
	 * The longest JSON value kept as is; a longer one is kept as hash and length.
	 */
	public const MAX_VALUE_BYTES = 2048;

	/**
	 * What a masked credential reads as.
	 */
	public const MASK = '********';

	/**
	 * Key names whose value is never written to the trail, compared without case.
	 */
	private const CREDENTIAL_KEYS = ['password', 'secret', 'token', 'apikey', 'clientsecret', 'privatekey'];

	/**
	 * Top-level fields the server derives on every save, and the version,
	 * which the row already carries as versionBefore and versionAfter.
	 */
	private const DERIVED = ['updated', 'created', 'facets', 'version'];

	/**
	 * Top-level fields diffed one level deeper.
	 */
	private const KEYED = ['configuration', 'authorization'];

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper      The audit trail, which seals the rows.
	 * @param IUserSession              $userSession Who made the edit.
	 * @param LoggerInterface           $logger      Receives a failed write.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a created schema or register.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity as stored.
	 *
	 * @return int The rows written: 1, or 0 when the write failed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordCreated(Schema|Register|OrganisationInterface $entity): int {
		$changed = $this->identity(entity: $entity) + ['properties' => $this->propertyNames(entity: $entity)];

		return $this->write(row: $this->row(entity: $entity, verb: 'created', changed: $changed));
	}//end recordCreated()

	/**
	 * Record an updated schema or register; a save that changed nothing writes nothing.
	 *
	 * @param Schema|Register|OrganisationInterface $old The entity before the save.
	 * @param Schema|Register|OrganisationInterface $new The entity as stored.
	 *
	 * @return int The rows written: 1, 0 for no change or a failed write.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordUpdated(Schema|Register|OrganisationInterface $old, Schema|Register|OrganisationInterface $new): int {
		$fields = $this->diff(old: $old->jsonSerialize(), new: $new->jsonSerialize());
		if ($fields === []) {
			return 0;
		}

		$changed = ['slug' => $this->identity(entity: $new)['slug'], 'fields' => $fields];
		if ($new instanceof OrganisationInterface === false) {
			$changed = self::versions(old: $old, new: $new) + ['fields' => $fields];
		}

		return $this->write(row: $this->row(entity: $new, verb: 'updated', changed: $changed));
	}//end recordUpdated()

	/**
	 * A versioned entity's slug and its version before and after the edit.
	 *
	 * @param Schema|Register $old The entity before.
	 * @param Schema|Register $new The entity after.
	 *
	 * @return array{slug: mixed, versionBefore: mixed, versionAfter: mixed}
	 */
	private static function versions(Schema|Register $old, Schema|Register $new): array {
		return [
			'slug' => $new->getSlug(),
			'versionBefore' => $old->getVersion(),
			'versionAfter' => $new->getVersion(),
		];
	}//end versions()

	/**
	 * Record a deleted schema or register, its definition kept only as a hash.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity as it was.
	 *
	 * @return int The rows written: 1, or 0 when the write failed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function recordDeleted(Schema|Register|OrganisationInterface $entity): int {
		$changed = $this->identity(entity: $entity) + [
			'propertyCount' => count($this->propertyNames(entity: $entity)),
			'sha256' => hash('sha256', (string)json_encode($entity->jsonSerialize())),
		];

		return $this->write(row: $this->row(entity: $entity, verb: 'deleted', changed: $changed));
	}//end recordDeleted()

	/**
	 * The changed paths between two serialised entities.
	 *
	 * Pure and public, so the rule can be tested against a table.
	 *
	 * @param array<string, mixed> $old The entity before, serialised.
	 * @param array<string, mixed> $new The entity after, serialised.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function diff(array $old, array $new): array {
		$fields = [];
		foreach ($this->keysOf(old: $old, new: $new) as $key) {
			if (in_array($key, self::DERIVED, true) === true) {
				continue;
			}

			$fields = array_merge($fields, $this->fieldChanges(key: $key, before: ($old[$key] ?? null), after: ($new[$key] ?? null)));
		}

		return $fields;
	}//end diff()

	/**
	 * The changes to one top-level field: per property, per key of a keyed map, or the field as one value.
	 *
	 * @param string|int $key    The field.
	 * @param mixed      $before Its value before.
	 * @param mixed      $after  Its value after.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fieldChanges(string|int $key, mixed $before, mixed $after): array {
		if ($key === 'properties') {
			return $this->propertyChanges(old: $before, new: $after);
		}

		if (in_array($key, self::KEYED, true) === true && $this->isMap(value: $before) === true && $this->isMap(value: $after) === true) {
			return $this->keyedChanges(prefix: (string)$key, old: (array)$before, new: (array)$after);
		}

		return $this->change(path: (string)$key, old: $before, new: $after);
	}//end fieldChanges()

	/**
	 * Per property and per keyword changes; a new or removed property is one entry.
	 *
	 * @param mixed $old The properties before.
	 * @param mixed $new The properties after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function propertyChanges(mixed $old, mixed $new): array {
		$old     = (array)($old ?? []);
		$new     = (array)($new ?? []);
		$changes = [];
		foreach ($this->keysOf(old: $old, new: $new) as $name) {
			$changes = array_merge(
				$changes,
				$this->oneProperty(path: 'properties.' . $name, before: ($old[$name] ?? null), after: ($new[$name] ?? null))
			);
		}

		return $changes;
	}//end propertyChanges()

	/**
	 * One property's changes: per keyword when it is a map on both sides, else the property as one value (added, removed or replaced).
	 *
	 * @param string $path   The property's path.
	 * @param mixed  $before The property before, null when absent.
	 * @param mixed  $after  The property after, null when absent.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function oneProperty(string $path, mixed $before, mixed $after): array {
		if ($this->isMap(value: $before) === true && $this->isMap(value: $after) === true) {
			return $this->keyedChanges(prefix: $path, old: $before, new: $after);
		}

		return $this->change(path: $path, old: $before, new: $after);
	}//end oneProperty()

	/**
	 * Per key changes under a prefix.
	 *
	 * @param string               $prefix The path so far.
	 * @param array<string, mixed> $old    The map before.
	 * @param array<string, mixed> $new    The map after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function keyedChanges(string $prefix, array $old, array $new): array {
		$changes = [];
		foreach ($this->keysOf(old: $old, new: $new) as $key) {
			$changes = array_merge($changes, $this->change(path: $prefix . '.' . $key, old: ($old[$key] ?? null), new: ($new[$key] ?? null)));
		}

		return $changes;
	}//end keyedChanges()

	/**
	 * One entry when the values differ, none when they are the same.
	 *
	 * @param string $path The path.
	 * @param mixed  $old  The value before.
	 * @param mixed  $new  The value after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 */
	private function change(string $path, mixed $old, mixed $new): array {
		if ($this->same(a: $old, b: $new) === true) {
			return [];
		}

		if ($this->namesCredential(path: $path) === true) {
			return [['path' => $path, 'old' => $this->maskIfPresent(value: $old), 'new' => $this->maskIfPresent(value: $new)]];
		}

		return [['path' => $path, 'old' => $this->stored(value: $old), 'new' => $this->stored(value: $new)]];
	}//end change()

	/**
	 * The value as written to the trail: credentials masked at any depth, long values hashed.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function stored(mixed $value): mixed {
		$value = $this->masked(value: $value);
		$json  = (string)json_encode($value);
		if (strlen($json) > self::MAX_VALUE_BYTES) {
			return ['sha256' => hash('sha256', $json), 'length' => strlen($json)];
		}

		return $value;
	}//end stored()

	/**
	 * The value with every credential-named key masked, at any depth.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function masked(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		foreach ($value as $key => $inner) {
			if (is_string($key) === true && $this->isCredentialKey(key: $key) === true) {
				$value[$key] = $this->maskIfPresent(value: $inner);
				continue;
			}

			$value[$key] = $this->masked(value: $inner);
		}

		return $value;
	}//end masked()

	/**
	 * Whether any segment of a path is a credential name.
	 *
	 * @param string $path The dotted path.
	 *
	 * @return bool
	 */
	private function namesCredential(string $path): bool {
		foreach (explode('.', $path) as $segment) {
			if ($this->isCredentialKey(key: $segment) === true) {
				return true;
			}
		}

		return false;
	}//end namesCredential()

	/**
	 * Whether a key names a credential.
	 *
	 * @param string $key The key.
	 *
	 * @return bool
	 */
	private function isCredentialKey(string $key): bool {
		return in_array(strtolower($key), self::CREDENTIAL_KEYS, true);
	}//end isCredentialKey()

	/**
	 * The mask for a value that was there, null for one that was not.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function maskIfPresent(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return self::MASK;
	}//end maskIfPresent()

	/**
	 * Loose for scalars ("1" equals 1), strict otherwise, key order ignored in maps.
	 *
	 * @param mixed $a One value.
	 * @param mixed $b The other.
	 *
	 * @return bool
	 */
	private function same(mixed $a, mixed $b): bool {
		if (is_scalar($a) === true && is_scalar($b) === true) {
			return ((string)$a === (string)$b);
		}

		return $this->canonical(value: $a) === $this->canonical(value: $b);
	}//end same()

	/**
	 * The value with every map's keys sorted.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === false) {
			ksort($value);
		}

		return array_map(fn (mixed $inner): mixed => $this->canonical(value: $inner), $value);
	}//end canonical()

	/**
	 * Whether a value is a map (an array with string keys, or empty).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isMap(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isMap()

	/**
	 * The keys of both maps, old order first.
	 *
	 * @param array<string, mixed> $old One map.
	 * @param array<string, mixed> $new The other.
	 *
	 * @return array<int, string|int>
	 */
	private function keysOf(array $old, array $new): array {
		return array_values(array_unique(array_merge(array_keys($old), array_keys($new)), SORT_REGULAR));
	}//end keysOf()

	/**
	 * Slug, title and version.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return array{slug: string|null, title: string|null, version: string|null}
	 */
	private function identity(Schema|Register|OrganisationInterface $entity): array {
		if ($entity instanceof OrganisationInterface) {
			$json = self::organisationJson(organisation: $entity);
			return [
				'slug' => self::stringOrNull(value: ($json['slug'] ?? null)),
				'title' => self::stringOrNull(value: ($json['name'] ?? null)),
				'version' => null,
			];
		}

		return ['slug' => $entity->getSlug(), 'title' => $entity->getTitle(), 'version' => $entity->getVersion()];
	}//end identity()

	/**
	 * A schema's property names; a register has none.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return array<int, string>
	 */
	private function propertyNames(Schema|Register|OrganisationInterface $entity): array {
		if ($entity instanceof Schema === false) {
			return [];
		}

		return array_map('strval', array_keys($entity->getProperties()));
	}//end propertyNames()

	/**
	 * The row: action, entity, organisation, actor and cause.
	 *
	 * @param Schema|Register|OrganisationInterface $entity  The entity.
	 * @param string                                $verb    created, updated or deleted.
	 * @param array<string, mixed>                  $changed The changed block.
	 *
	 * @return AuditTrail
	 */
	private function row(Schema|Register|OrganisationInterface $entity, string $verb, array $changed): AuditTrail {
		$cause = (new WriteCause())->current();

		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		// REQ-HSA-011: configuration history, read apart from record history.
		$row->setCategory(AuditCategory::ADMINISTRATIVE);
		$this->setActor(row: $row);
		$row->setOrganisationId($this->organisationOf(entity: $entity));
		$row->setChanged($changed);
		$row->setCause($cause['cause']);
		$row->setCauseRun($cause['run']);
		$row->setCreated(new DateTime());
		self::nameEntity(row: $row, entity: $entity, verb: $verb);

		return $row;
	}//end row()

	/**
	 * Set who made the edit: the signed-in user, or the system.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return void
	 */
	private function setActor(AuditTrail $row): void {
		$user = $this->userSession->getUser();
		$row->setUser($user?->getUID() ?? 'system');
		$row->setUserName($user?->getDisplayName() ?? 'System');
	}//end setActor()

	/**
	 * Set the row's action, and the schema or register it names, by the kind of entity edited.
	 *
	 * @param AuditTrail                             $row    The row.
	 * @param Schema|Register|OrganisationInterface $entity The entity edited.
	 * @param string                                 $verb   created, updated or deleted.
	 *
	 * @return void
	 */
	private static function nameEntity(AuditTrail $row, Schema|Register|OrganisationInterface $entity, string $verb): void {
		if ($entity instanceof Schema) {
			$row->setAction('schema.' . $verb);
			$row->setSchema($entity->getId());
			$row->setSchemaUuid($entity->getUuid());
			return;
		}

		if ($entity instanceof OrganisationInterface) {
			$row->setAction('organisation.' . $verb);
			return;
		}

		$row->setAction('register.' . $verb);
		$row->setRegister($entity->getId());
		$row->setRegisterUuid($entity->getUuid());
	}//end nameEntity()

	/**
	 * The organisation a row belongs to: the entity's own, or the organisation itself.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return string|null
	 */
	private function organisationOf(Schema|Register|OrganisationInterface $entity): ?string {
		if ($entity instanceof OrganisationInterface) {
			return self::stringOrNull(value: (self::organisationJson(organisation: $entity)['uuid'] ?? null));
		}

		return $entity->getOrganisation();
	}//end organisationOf()

	/**
	 * An organisation as it serialises; the Kernel interface exposes nothing else.
	 *
	 * @param OrganisationInterface $organisation The organisation.
	 *
	 * @return array<string, mixed>
	 */
	private static function organisationJson(OrganisationInterface $organisation): array {
		$json = $organisation->jsonSerialize();
		if (is_array($json) === false) {
			return [];
		}

		return $json;
	}//end organisationJson()

	/**
	 * A string, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end stringOrNull()

	/**
	 * Write one row; a failure is logged at ERROR and returns 0.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return int
	 */
	private function write(AuditTrail $row): int {
		return (new AuditRowWriter(mapper: $this->mapper, logger: $this->logger))->write(
			rows: [$row],
			failure: '[EntityEditAuditor] Could not record a ' . $row->getAction() . ' edit; the edit itself was stored'
		);
	}//end write()
}//end class
