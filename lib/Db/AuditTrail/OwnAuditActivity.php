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
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditTrail;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Exception\AuditTrailsDisabledException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\Audit\AuditWindow;
use OCA\OpenRegister\Kernel\Contracts\Compliance\Audit\OwnAuditActivityInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionSettingsInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads the audit rows whose actor is the given user and nobody else.
 *
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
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
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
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
	 * The entries of one actor in the window, oldest first.
	 *
	 * @param string      $userId The actor.
	 * @param AuditWindow $window The stretch of time.
	 *
	 * @return list<array{created: string, action: string, register: string, schema: string, object: string, title: string, app: string}>
	 *
	 * @throws AuditTrailsDisabledException When audit trails are switched off.
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	#[\Override]
	public function entriesOf(string $userId, AuditWindow $window): array {
		if ($this->isEnabled() === false) {
			throw new AuditTrailsDisabledException(message: 'Audit trails are switched off');
		}

		// Purged rows keep an empty actor, so an empty user id would match other people's entries.
		if (trim($userId) === '') {
			return [];
		}

		$result  = $this->query(userId: $userId, window: $window)->executeQuery();
		$entries = [];
		while (($row = $result->fetch()) !== false) {
			$entries[] = self::entryOf(row: $row);
		}

		$result->closeCursor();

		return $entries;
	}//end entriesOf()

	/**
	 * The query: one actor, one window, oldest first, bounded.
	 *
	 * @param string      $userId The actor.
	 * @param AuditWindow $window The stretch of time.
	 *
	 * @return IQueryBuilder
	 */
	private function query(string $userId, AuditWindow $window): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('a.created', 'a.action', 'a.object_uuid', 'a.changed')
			->addSelect('r.slug AS register_slug', 'r.application AS app', 's.slug AS schema_slug')
			->from('openregister_audit_trails', 'a')
			->leftJoin('a', 'openregister_registers', 'r', $qb->expr()->eq('r.uuid', 'a.register_uuid'))
			->leftJoin('a', 'openregister_schemas', 's', $qb->expr()->eq('s.uuid', 'a.schema_uuid'))
			->where($qb->expr()->eq('a.user', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gte('a.created', $qb->createNamedParameter($window->start(), IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->lt('a.created', $qb->createNamedParameter($window->end(), IQueryBuilder::PARAM_STR)))
			->orderBy('a.created', 'ASC')
			->setMaxResults(self::LIMIT);

		return $qb;
	}//end query()

	/**
	 * One result row as an entry.
	 *
	 * @param array<string, mixed> $row The joined row.
	 *
	 * @return array{created: string, action: string, register: string, schema: string, object: string, title: string, app: string}
	 */
	private static function entryOf(array $row): array {
		return [
			'created'  => (new DateTimeImmutable((string)$row['created'], new DateTimeZone('UTC')))->format(DATE_ATOM),
			'action'   => (string)$row['action'],
			'register' => (string)($row['register_slug'] ?? ''),
			'schema'   => (string)($row['schema_slug'] ?? ''),
			'object'   => (string)($row['object_uuid'] ?? ''),
			'title'    => self::titleOf(changed: $row['changed'] ?? null),
			'app'      => (string)($row['app'] ?? ''),
		];
	}//end entryOf()

	/**
	 * The object's title or name from the stored change, when it names one; '' otherwise.
	 *
	 * @param mixed $changed The stored change (JSON text or null).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
	 */
	public static function titleOf(mixed $changed): string {
		$decoded = null;
		if (is_string($changed) === true) {
			$decoded = json_decode($changed, true);
		}

		if (is_array($decoded) === false) {
			return '';
		}

		return self::firstText(values: [$decoded['title'] ?? null, $decoded['name'] ?? null]);
	}//end titleOf()

	/**
	 * The first value that is text, reading a `{old, new}` change as its new side.
	 *
	 * @param list<mixed> $values The candidates, in order.
	 *
	 * @return string
	 */
	private static function firstText(array $values): string {
		foreach ($values as $value) {
			$text = $value;
			if (is_array($value) === true) {
				$text = $value['new'] ?? ($value[1] ?? null);
			}

			if (is_string($text) === true && $text !== '') {
				return $text;
			}
		}

		return '';
	}//end firstText()
}//end class
