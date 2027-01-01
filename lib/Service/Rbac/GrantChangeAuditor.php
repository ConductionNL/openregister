<?php

/**
 * Records who widened or narrowed access to a record, on the hash-chained trail.
 *
 * A holder of the special right `grant_manage` (and the owner, and an
 * administrator) can grant, revoke and name the owning group of a record, and
 * an administrator can change which groups hold the right. Before this, none
 * of those writes left an audit entry, while an ownership handover did, so
 * "who let this principal in, and when" was the one question about a record's
 * access the trail could not answer.
 *
 * Every entry goes through {@see AuditTrailMapper}, which seals it into the
 * chain like any other; there is no second log. The right's own list is not
 * an object, so its change is a settings change and is written by
 * {@see SettingsChangeAuditor}, on the same chain.
 *
 * FAIL-SOFT, like the settings auditor: the grant has already been stored when
 * this runs, and failing here would report a failed grant for access that was
 * in fact given. A missing entry is logged at ERROR instead.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\AuditRecording;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a change of who may reach a record into audit-trail entries.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
class GrantChangeAuditor implements GrantChangeAuditorInterface {

	/**
	 * The typed action a grant on a record writes.
	 *
	 * @var string
	 */
	public const ACTION_GRANTED = 'grant_added';

	/**
	 * The typed action a revoked grant writes.
	 *
	 * @var string
	 */
	public const ACTION_REVOKED = 'grant_revoked';

	/**
	 * The typed action a change of a record's owning group writes.
	 *
	 * @var string
	 */
	public const ACTION_OWNER_GROUP = 'owner_group_changed';

	/**
	 * The typed action a change of a record's own deny list writes.
	 *
	 * @var string
	 */
	public const ACTION_DENY = 'deny_changed';

	/**
	 * The trail, which owns the chain.
	 *
	 * @var AuditTrailMapperInterface
	 */
	private readonly AuditTrailMapperInterface $mapper;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param AuditRecording        $audit    The trail, which owns the chain, and the log a failed write goes to.
	 * @param SettingsChangeAuditor $settings Writes the change of an organisation's special right list.
	 */
	public function __construct(
		AuditRecording $audit,
		private readonly SettingsChangeAuditor $settings,
	) {
		$this->mapper = $audit->trail;
		$this->logger = $audit->logger;
	}//end __construct()

	/**
	 * Record a grant on a record.
	 *
	 * @param ObjectEntity $object The record.
	 * @param array<string, mixed> $grant The grant as created: `id`, `type`, `sharedWith`, `permissions`, `verbs`.
	 * @param string|null $admittedAs How the caller was admitted (GrantManageGuard::AS_OWNER or ::AS_HOLDER).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function recordGrant(ObjectEntity $object, array $grant, ?string $admittedAs): void {
		$changed = $this->describe(grant: $grant, admittedAs: $admittedAs);
		$this->write(object: $object, entry: new GrantAuditEntry(action: self::ACTION_GRANTED, changed: $changed));
	}//end recordGrant()

	/**
	 * Record a revoked grant on a record.
	 *
	 * @param ObjectEntity $object The record.
	 * @param array<string, mixed> $grant The grant as it was: `id`, `type`, `sharedWith`, `permissions`.
	 * @param string|null $admittedAs How the caller was admitted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function recordRevoke(ObjectEntity $object, array $grant, ?string $admittedAs): void {
		$changed = $this->describe(grant: $grant, admittedAs: $admittedAs);
		$this->write(object: $object, entry: new GrantAuditEntry(action: self::ACTION_REVOKED, changed: $changed));
	}//end recordRevoke()

	/**
	 * Record a change of a record's owning group.
	 *
	 * @param ObjectEntity $object The record.
	 * @param string|null $before The owning group before, or null for none.
	 * @param string|null $after The owning group after, or null for none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function recordOwnerGroup(ObjectEntity $object, ?string $before, ?string $after): void {
		if ($before === $after) {
			return;
		}

		$this->write(
			object: $object,
			entry: new GrantAuditEntry(action: self::ACTION_OWNER_GROUP, changed: ['ownerGroup' => ['old' => $before, 'new' => $after]])
		);
	}//end recordOwnerGroup()

	/**
	 * Record a change of a record's own deny list.
	 *
	 * @param ObjectEntity                       $object The record.
	 * @param array<string, array<int, string>> $before The deny list before.
	 * @param array<string, array<int, string>> $after  The deny list after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-rule-may-deny-a-verb-and-a-deny-is-not-overridden-req-ppd-002
	 */
	public function recordDeny(ObjectEntity $object, array $before, array $after): void {
		if ($before === $after) {
			return;
		}

		$this->write(object: $object, entry: new GrantAuditEntry(action: self::ACTION_DENY, changed: ['deny' => ['old' => $before, 'new' => $after]]));
	}//end recordDeny()

	/**
	 * Record a change of the groups that hold the special right on an organisation's records.
	 *
	 * @param string             $organisationUuid The organisation.
	 * @param SpecialRightChange $change           The list before and after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function recordSpecialRight(string $organisationUuid, SpecialRightChange $change): void {
		$key = 'organisation ' . $organisationUuid . ': ' . OrganisationSpecialRights::GRANT_MANAGE;

		$this->settings->recordUpdate(app: 'openregister', before: [$key => $change->before], after: [$key => $change->after]);
	}//end recordSpecialRight()

	/**
	 * What of a grant the entry names.
	 *
	 * @param array<string, mixed> $grant The grant.
	 * @param string|null $admittedAs How the caller was admitted.
	 *
	 * @return array<string, mixed> The change set of the entry.
	 */
	private function describe(array $grant, ?string $admittedAs): array {
		return [
			'grant' => $grant['id'] ?? null,
			'type' => $grant['type'] ?? null,
			'sharedWith' => $grant['sharedWith'] ?? null,
			'permissions' => $grant['permissions'] ?? null,
			'verbs' => ($grant['verbs'] ?? []),
			'admittedAs' => $admittedAs,
		];
	}//end describe()

	/**
	 * Write one entry; never throws.
	 *
	 * @param ObjectEntity    $object The record.
	 * @param GrantAuditEntry $entry  The typed action and its change set.
	 *
	 * @return void
	 */
	private function write(ObjectEntity $object, GrantAuditEntry $entry): void {
		try {
			$this->mapper->recordObjectEvent(event: new ObjectAuditEvent(object: $object, action: $entry->action, context: $entry->changed));
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[GrantChangeAuditor] Could not record a change of who may reach a record; the change itself was stored',
				context: $this->failureContext(object: $object, entry: $entry) + ['exception' => $e->getMessage()]
			);
		}
	}//end write()

	/**
	 * What the log line of a failed write names.
	 *
	 * @param ObjectEntity    $object The record.
	 * @param GrantAuditEntry $entry  The entry that was not recorded.
	 *
	 * @return array<string, mixed> The context of the log line, without the exception.
	 */
	private function failureContext(ObjectEntity $object, GrantAuditEntry $entry): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'action' => $entry->action,
			'uuid' => $object->getUuid(),
		];
	}//end failureContext()
}//end class
