<?php

/**
 * Backfills already-adopted flows from the retired object stores.
 *
 * Moving flow storage to `oc_openregister_flows` pointed the engine at a table
 * that starts empty. Flows an operator had already adopted — enabled, owned, on
 * a cron — therefore stop dispatching the moment the new store goes live, and a
 * flow that silently stops is indistinguishable from one that never fired. This
 * step carries those definitions across so the cutover is not an outage.
 *
 * Two things make this a migration rather than an import:
 *
 * - It preserves `enabled` and `owner`. A *declared* flow (`x-openregister-flows`)
 *   lands disabled and ownerless because nobody has adopted it yet. These rows
 *   were adopted, by a human, deliberately — resetting them would be data loss
 *   dressed up as safety.
 * - It is one-way and idempotent. Re-running never resurrects a flow an operator
 *   has since disabled, because a uuid already present is skipped outright.
 *
 * The guard that matters: a flow is carried across DISABLED, regardless of its
 * source state, when its cron fires more often than every five minutes. A stale
 * every-minute flow is exactly the kind of residue a test run leaves behind, and
 * an indiscriminate backfill would start firing it against production data on
 * the next cron tick. Landing it disabled keeps the definition and withholds the
 * dispatch; `$output` names each one so the operator can re-enable knowingly.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use DateTime;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IParameter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Copies live flow objects into the native flow table.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class Version1Date20260803000200 extends SimpleMigrationStep {

	/**
	 * The columns a per-schema object table must have to BE a flow store.
	 *
	 * Identifying the source by column signature rather than by a configured
	 * register/schema id is deliberate: `flow_register`/`flow_schema` were
	 * optional app-config, so on most instances they are unset and every app
	 * that owned flows picked its own register. A table carrying all of these
	 * columns is a flow store no matter which register it belongs to.
	 *
	 * @var array<int, string>
	 */
	private const FLOW_COLUMNS = ['name', 'trigger', 'enabled', 'nodes', 'edges', 'owner'];

	/**
	 * The legacy columns copied as they are, as a string or null.
	 *
	 * @var array<int, string>
	 */
	private const COPIED_TEXT_COLUMNS = ['name', 'description', 'trigger', 'trigger_register', 'trigger_schema', 'cron', 'notes'];

	/**
	 * The legacy columns copied as JSON text, or null.
	 *
	 * @var array<int, string>
	 */
	private const COPIED_JSON_COLUMNS = ['nodes', 'edges', 'limits'];

	/**
	 * Crons at or below this many minutes are not carried across enabled.
	 *
	 * @var integer
	 */
	private const MIN_SAFE_CRON_MINUTES = 5;

	/**
	 * The database connection.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	/**
	 * The system configuration, read for the table prefix.
	 *
	 * @var IConfig
	 */
	private IConfig $config;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 * @param IConfig $config The system configuration.
	 */
	public function __construct(IDBConnection $db, IConfig $config) {
		$this->db = $db;
		$this->config = $config;

	}//end __construct()

	/**
	 * Copy adopted flows out of the object stores and into the native table.
	 *
	 * Runs after the schema change so `openregister_flows` is guaranteed to
	 * exist. Raw SQL rather than ObjectService throughout: a migration has no
	 * user session, so anything that consults RBAC would read as "denied" and
	 * copy nothing — a silent, total no-op that still reports success.
	 *
	 * @param IOutput $output Migration output.
	 * @param Closure $schemaClosure Schema closure returning an ISchemaWrapper.
	 * @param array $options Migration options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$sources = $this->findFlowTables(schema: $schemaClosure());
		if (empty($sources) === true) {
			$output->info('No legacy flow object stores found; nothing to backfill.');
			return;
		}

		$tally = ['copied' => 0, 'skipped' => 0, 'held' => 0];
		foreach ($sources as $table => $app) {
			foreach ($this->readLiveFlows(table: $table) as $row) {
				$outcome = $this->copyRow(row: $row, app: $app);
				$tally[$outcome]++;
				if ($outcome === 'held') {
					$output->warning(self::heldWarning(row: $row));
				}
			}
		}

		// A held flow is copied too, only disabled.
		$output->info(
			sprintf(
				'Flow backfill: %d copied, %d skipped (already present or unusable), %d held disabled.',
				$tally['copied'] + $tally['held'],
				$tally['skipped'],
				$tally['held']
			)
		);
	}//end postSchemaChange()

	/**
	 * Copy one legacy flow row, disabled when its cron fires too often to auto-enable.
	 *
	 * @param array<string, mixed> $row The legacy row.
	 * @param string               $app The owning app id.
	 *
	 * @return string 'skipped' (no uuid or already present), 'held' (copied disabled) or 'copied'.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function copyRow(array $row, string $app): string {
		if ($this->isCopyable(row: $row) === false) {
			return 'skipped';
		}

		$held = $this->isHeld(row: $row);
		$this->insertFlow(row: $row, flow: ['app' => $app, 'enabled' => $held === false && $this->isTruthy(value: ($row['enabled'] ?? null))]);

		if ($held === true) {
			return 'held';
		}

		return 'copied';
	}//end copyRow()

	/**
	 * Whether a legacy row has a uuid that is not in the flow store yet.
	 *
	 * @param array<string, mixed> $row The legacy row.
	 *
	 * @return bool True when the row may be copied.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function isCopyable(array $row): bool {
		$uuid = ($row['_uuid'] ?? null);

		return $uuid !== null && $uuid !== '' && $this->alreadyPresent(uuid: $uuid) === false;
	}//end isCopyable()

	/**
	 * Whether an enabled legacy flow is held disabled because its cron fires too often.
	 *
	 * @param array<string, mixed> $row The legacy row.
	 *
	 * @return bool True when the flow is held.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function isHeld(array $row): bool {
		return $this->isTruthy(value: ($row['enabled'] ?? null)) === true
			&& $this->cronIsTooFrequent(cron: ($row['cron'] ?? null)) === true;
	}//end isHeld()

	/**
	 * The warning for a flow carried across disabled.
	 *
	 * @param array<string, mixed> $row The legacy row.
	 *
	 * @return string The warning.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private static function heldWarning(array $row): string {
		return sprintf(
			'Flow "%s" carried across DISABLED: cron "%s" fires more often than every %d minutes.',
			(string)($row['name'] ?? $row['_uuid']),
			(string)$row['cron'],
			self::MIN_SAFE_CRON_MINUTES
		);
	}//end heldWarning()

	/**
	 * Every per-schema object table that carries the flow column signature.
	 *
	 * @param ISchemaWrapper $schema The live schema.
	 *
	 * @return array<string, string> Table name mapped to the owning app id.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function findFlowTables(ISchemaWrapper $schema): array {
		$prefix = $this->config->getSystemValueString('dbtableprefix', 'oc_');
		$found = [];

		foreach ($schema->getTables() as $table) {
			$name    = $table->getName();
			$missing = array_filter(self::FLOW_COLUMNS, fn (string $column): bool => $table->hasColumn($column) === false);
			if (str_starts_with($name, $prefix . 'openregister_table_') === false || $missing !== []) {
				continue;
			}

			$found[$name] = $this->appForTable(table: $name, prefix: $prefix);
		}

		return $found;
	}//end findFlowTables()

	/**
	 * The app that owns a per-schema table, via its register's slug.
	 *
	 * Falls back to `openregister` rather than guessing: a flow with a wrong
	 * `app` would be filtered out of the owning app's list and look deleted.
	 *
	 * @param string $table The full table name.
	 * @param string $prefix The database table prefix.
	 *
	 * @return string The owning app id.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function appForTable(string $table, string $prefix): string {
		$suffix = substr($table, strlen($prefix . 'openregister_table_'));
		$parts = explode('_', $suffix);
		if (count($parts) < 2 || ctype_digit($parts[0]) === false) {
			return 'openregister';
		}

		$slug = $this->registerSlug(registerId: (int)$parts[0]);
		if ($slug === '') {
			return 'openregister';
		}

		return $slug;
	}//end appForTable()

	/**
	 * The slug of a register, or an empty string when it has none or does not exist.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return string The slug, or ''.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function registerSlug(int $registerId): string {
		$qb = $this->db->getQueryBuilder();
		$qb->select('slug')
			->from('openregister_registers')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($registerId)));

		$result = $qb->executeQuery();
		$slug   = $result->fetchOne();
		$result->closeCursor();

		// A missing row reads as false and a null slug as null: both become ''.
		return (string)$slug;
	}//end registerSlug()

	/**
	 * The undeleted rows of one legacy flow table.
	 *
	 * `_deleted is null` is load-bearing: OpenRegister deletes are soft, so
	 * without it a backfill resurrects every flow anyone has ever removed.
	 *
	 * @param string $table The source table name.
	 *
	 * @return array<int, array> The live rows.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function readLiveFlows(string $table): array {
		$sql = 'SELECT * FROM `' . $table . '` WHERE `_deleted` IS NULL';
		$result = $this->db->executeQuery($sql);
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end readLiveFlows()

	/**
	 * Whether a uuid is already in the native store.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return boolean True when the flow is already present.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function alreadyPresent(string $uuid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_flows')
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$found = $result->fetchOne();
		$result->closeCursor();

		return $found !== false && $found !== null;
	}//end alreadyPresent()

	/**
	 * Whether a cron expression fires more often than the safe floor.
	 *
	 * Only the minute field is inspected, and only for the two forms that can
	 * produce sub-five-minute firing: a bare wildcard, and a wildcard with a
	 * step value. Anything this cannot parse
	 * is treated as safe — a backfill that disabled flows on a cron it merely
	 * failed to understand would be its own outage.
	 *
	 * @param string|null $cron The cron expression.
	 *
	 * @return boolean True when the cron fires too often to auto-enable.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function cronIsTooFrequent(?string $cron): bool {
		// A null or blank cron splits into one empty field, so it reads as unparsable and safe.
		$fields = preg_split('/\s+/', trim((string)$cron));
		if ($fields === false || count($fields) < 5) {
			return false;
		}

		return self::minuteIsTooFrequent(minute: $fields[0]);
	}//end cronIsTooFrequent()

	/**
	 * Whether a cron minute field fires more often than the safe floor: a bare wildcard, or a wildcard step below it.
	 *
	 * @param string $minute The minute field.
	 *
	 * @return bool True when it fires too often.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private static function minuteIsTooFrequent(string $minute): bool {
		if ($minute === '*') {
			return true;
		}

		return preg_match('#^\*/(\d+)$#', $minute, $matches) === 1 && (int)$matches[1] < self::MIN_SAFE_CRON_MINUTES;
	}//end minuteIsTooFrequent()

	/**
	 * Read a stored boolean that may be a bool, an int or a string.
	 *
	 * The object stores are backed by different database platforms, so the same
	 * `enabled` value arrives as `true`, `1`, `'1'` or `'t'` depending on where
	 * it is read from.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return boolean The value as a boolean.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function isTruthy($value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_int($value) === true) {
			return $value === 1;
		}

		if (is_string($value) === true) {
			return in_array(strtolower($value), ['1', 't', 'true', 'yes'], true);
		}

		return false;
	}//end isTruthy()

	/**
	 * Write one legacy row into the native flow table.
	 *
	 * `retention_days`, `audit_enabled` and `oversight_enabled` are left NULL on
	 * purpose — NULL means "inherit the instance default", so a migrated flow
	 * follows admin settings instead of freezing today's values into every row.
	 *
	 * @param array $row The legacy row.
	 * @param array $flow The owning app id (`app`) and the enabled state to write (`enabled`).
	 *
	 * @psalm-param array{app: string, enabled: bool} $flow
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function insertFlow(array $row, array $flow): void {
		$now    = new DateTime();
		$qb     = $this->db->getQueryBuilder();
		$values = [
			'uuid'         => $qb->createNamedParameter((string)$row['_uuid']),
			'app'          => $qb->createNamedParameter($flow['app']),
			'enabled'      => $qb->createNamedParameter($flow['enabled'], 'boolean'),
			'owner'        => $qb->createNamedParameter($this->str(value: ($row['owner'] ?? ($row['_owner'] ?? null)))),
			'organisation' => $qb->createNamedParameter($this->str(value: ($row['_organisation'] ?? null))),
			'created'      => $qb->createNamedParameter($now, 'datetime'),
			'updated'      => $qb->createNamedParameter($now, 'datetime'),
		];

		$qb->insert('openregister_flows')->values($values + $this->copiedValues(qb: $qb, row: $row));
		$qb->executeStatement();

	}//end insertFlow()

	/**
	 * The named parameters of the columns copied from the legacy row: text as a string or null, JSON as text or null.
	 *
	 * @param IQueryBuilder        $qb  The insert being built.
	 * @param array<string, mixed> $row The legacy row.
	 *
	 * @return array<string, IParameter> Column name to named parameter.
	 */
	private function copiedValues(IQueryBuilder $qb, array $row): array {
		$text = array_map(
			fn (string $column): IParameter => $qb->createNamedParameter($this->str(value: ($row[$column] ?? null))),
			self::COPIED_TEXT_COLUMNS
		);
		$json = array_map(
			fn (string $column): IParameter => $qb->createNamedParameter($this->json(value: ($row[$column] ?? null))),
			self::COPIED_JSON_COLUMNS
		);

		return array_combine(self::COPIED_TEXT_COLUMNS, $text) + array_combine(self::COPIED_JSON_COLUMNS, $json);
	}//end copiedValues()

	/**
	 * Normalise a stored scalar to a string or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The value as a string, or null when absent.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function str($value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		return (string)$value;
	}//end str()

	/**
	 * Normalise a stored JSON column to a JSON string.
	 *
	 * Legacy rows store these as JSON text already; re-encoding an array covers
	 * the platforms that hand back a decoded value.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The value as JSON text, or null when absent.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function json($value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		if (is_string($value) === true) {
			return $value;
		}

		return self::encoded(value: $value);
	}//end json()

	/**
	 * A decoded value encoded as JSON text, or null when it cannot be encoded.
	 *
	 * @param mixed $value The decoded value.
	 *
	 * @return string|null The JSON text, or null.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private static function encoded($value): ?string {
		$encoded = json_encode($value);

		if ($encoded === false) {
			return null;
		}

		return $encoded;
	}//end encoded()
}//end class
