<?php

/**
 * OwnAuditActivity: one user's own audit entries for a stretch of time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditTrail;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Exception\AuditTrailsDisabledException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\OwnAuditActivityInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionSettingsInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads the audit rows whose actor is the given user and nobody else.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */
final class OwnAuditActivity implements OwnAuditActivityInterface {

	/**
	 * The most rows one call returns.
	 *
	 * @var integer
	 */
	public const LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection              $db       The database.
	 * @param RetentionSettingsInterface $settings Says whether audit trails are on.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly RetentionSettingsInterface $settings,
	) {
	}//end __construct()

	/**
	 * Whether audit trails are switched on; on when the setting cannot be read.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	#[\Override]
	public function isEnabled(): bool {
		try {
			return (bool)($this->settings->getRetentionSettingsOnly()['auditTrailsEnabled'] ?? true);
		} catch (Throwable) {
			return true;
		}
	}//end isEnabled()

	/**
	 * The entries of one actor in [from, until), oldest first.
	 *
	 * @param string            $userId The actor.
	 * @param DateTimeImmutable $from   First moment included.
	 * @param DateTimeImmutable $until  First moment not included.
	 *
	 * @return list<array{created: string, action: string, register: string, schema: string, object: string, title: string, app: string}>
	 *
	 * @throws AuditTrailsDisabledException When audit trails are switched off.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	#[\Override]
	public function entriesOf(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): array {
		if ($this->isEnabled() === false) {
			throw new AuditTrailsDisabledException(message: 'Audit trails are switched off');
		}

		$utc = new DateTimeZone('UTC');
		$start = $from->setTimezone($utc)->format('Y-m-d H:i:s');
		$end   = $until->setTimezone($utc)->format('Y-m-d H:i:s');
		$qb    = $this->db->getQueryBuilder();
		$qb->select('a.created', 'a.action', 'a.object_uuid', 'a.changed')
			->addSelect('r.slug AS register_slug', 'r.application AS app', 's.slug AS schema_slug')
			->from('openregister_audit_trails', 'a')
			->leftJoin('a', 'openregister_registers', 'r', $qb->expr()->eq('r.uuid', 'a.register_uuid'))
			->leftJoin('a', 'openregister_schemas', 's', $qb->expr()->eq('s.uuid', 'a.schema_uuid'))
			->where($qb->expr()->eq('a.user', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gte('a.created', $qb->createNamedParameter($start, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->lt('a.created', $qb->createNamedParameter($end, IQueryBuilder::PARAM_STR)))
			->orderBy('a.created', 'ASC')
			->setMaxResults(self::LIMIT);

		$result  = $qb->executeQuery();
		$entries = [];
		while (($row = $result->fetch()) !== false) {
			$entries[] = [
				'created'  => (new DateTimeImmutable((string)$row['created'], $utc))->format(DATE_ATOM),
				'action'   => (string)$row['action'],
				'register' => (string)($row['register_slug'] ?? ''),
				'schema'   => (string)($row['schema_slug'] ?? ''),
				'object'   => (string)($row['object_uuid'] ?? ''),
				'title'    => self::titleOf(changed: $row['changed'] ?? null),
				'app'      => (string)($row['app'] ?? ''),
			];
		}

		$result->closeCursor();

		return $entries;
	}//end entriesOf()

	/**
	 * The object's title or name from the stored change, when it names one; '' otherwise.
	 *
	 * @param mixed $changed The stored change (JSON text or null).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public static function titleOf(mixed $changed): string {
		$decoded = null;
		if (is_string($changed) === true) {
			$decoded = json_decode($changed, true);
		}

		if (is_array($decoded) === false) {
			return '';
		}

		foreach (['title', 'name'] as $key) {
			$value = $decoded[$key] ?? null;
			if (is_array($value) === true) {
				$value = $value['new'] ?? ($value[1] ?? null);
			}

			if (is_string($value) === true && $value !== '') {
				return $value;
			}
		}

		return '';
	}//end titleOf()
}//end class
