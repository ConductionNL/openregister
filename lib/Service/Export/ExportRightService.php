<?php

/**
 * ExportRightService — may read and may take it all with you are two grants.
 *
 * OpenRegister exported well and gated the export behind `read`, which means
 * every reader could take the whole set off the instance. The AVG treats
 * reading a record and transferring a dataset as different acts, and so does
 * this service: `export` is its own verb, evaluated beside `read` on every
 * export path, the API included.
 *
 * DEFAULTS TO GRANTED, deliberately (design D-2). A verb that ships denied
 * breaks every instance on the morning of the upgrade, and a security control
 * that arrives silently gets turned off in a hurry. So a schema whose
 * authorization block says nothing about `export` falls back to its `read`
 * grant, and an administrator narrows it by writing the key. Once the key is
 * written it is the only rule: falling back to `read` after an administrator
 * has said who may export would make the control unenforceable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Kernel\Contracts\Configuration\ExportRightInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Decides whether a caller holds the right to export, and names the verb when
 * they do not.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * ACTION (`export`) and FALLBACK_ACTION (`read`) are inherited from
 * ExportRightInterface.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
class ExportRightService implements ExportRightInterface {
	/**
	 * The principal an anonymous caller acts as.
	 *
	 * @var string
	 */
	public const PUBLIC_PRINCIPAL = 'public';

	/**
	 * The principal every signed-in caller is.
	 *
	 * @var string
	 */
	public const AUTHENTICATED_PRINCIPAL = 'authenticated';

	/**
	 * Wire the RBAC collaborators.
	 *
	 * @param PermissionHandlerInterface $permissionHandler Canonical RBAC verdict.
	 * @param IUserSession      $userSession       The calling principal.
	 * @param IGroupManager     $groupManager      Administrator bypass.
	 * @param LoggerInterface   $logger            PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PermissionHandlerInterface $permissionHandler,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The refusal for the session's caller, or null when they may export.
	 *
	 * @param Schema|null       $schema The schema being exported, when it resolves.
	 * @param ObjectEntity|null $object The one object the export is about, when there is one.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function refusalFor(?Schema $schema, ?ObjectEntity $object = null): ?ExportRefusedException {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new ExportRefusedException(
				rule: 'not-authenticated',
				reason: 'Exporting requires an authenticated caller.',
				statusCode: 401
			);
		}

		return $this->refusalForUid(schema: $schema, userId: $user->getUID(), object: $object);
	}//end refusalFor()

	/**
	 * The refusal for the session's caller exporting a list, or null when they may.
	 *
	 * For an export that names no object AND reads its rows as the session
	 * caller with RBAC applied (the list export endpoint), so the row filter
	 * the list page uses decides which rows go in the file. On the `read`
	 * fallback (the schema declares no `export` key) a caller whose only
	 * matching read grant is a row grant (a rule with a `match` condition)
	 * is held: under the fallback `export` IS `read`, so the rows they may
	 * read are the rows they may export (REQ-EXP-003, design D-1). A declared
	 * `export` key keeps refusing such a caller, because the rows are filtered
	 * by `read`, not by `export` (design D-2). An enforced deny on `read`
	 * still refuses (design D-3).
	 *
	 * A path that reads its rows any other way (a scheduled run, a job acting
	 * as an owner without their session) asks {@see refusalForUid()} instead
	 * and keeps refusing row-grant holders.
	 *
	 * @param Schema|null $schema The schema being exported, when it resolves.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/changes/export-row-grants-for-a-filtered-list/specs/authorization-rbac/spec.md
	 */
	public function refusalForFilteredList(?Schema $schema): ?ExportRefusedException {
		$refusal = $this->refusalFor(schema: $schema);
		$userId  = $this->userSession->getUser()?->getUID();
		if ($refusal === null
			|| $schema === null
			|| $userId === null
			|| $refusal->getRule() !== 'export-right-missing'
			|| $this->declaresExport(schema: $schema) === true
		) {
			return $refusal;
		}

		if ($this->holdsReadRowGrant(schema: $schema, userId: $userId) === true) {
			return null;
		}

		return $refusal;
	}//end refusalForFilteredList()

	/**
	 * Whether the principal holds a row grant on `read` that no enforced deny removes.
	 *
	 * A row grant is a `read` entry with a non-empty `match` whose principal
	 * the caller is: `public`, `authenticated`, a group they are in, or a
	 * user override naming them. Which rows it selects is not decided here;
	 * the export's RBAC-filtered row read decides that. An unreadable rule
	 * or a deny check that throws holds nothing.
	 *
	 * @param Schema $schema The schema.
	 * @param string $userId The principal.
	 *
	 * @return bool True when such a grant is held.
	 */
	private function holdsReadRowGrant(Schema $schema, string $userId): bool {
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $schema);
			$denial        = $this->permissionHandler->enforcedDenialFor(
				question: (new DenialQuestion(authorization: $authorization, action: self::FALLBACK_ACTION))->about(principals: [], object: null),
				userId: $userId,
				context: ['schemaId' => $schema->getId(), 'path' => 'export']
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ExportRight] Row grant unreadable, refusing the list export',
				context: ['schema' => $schema->getId(), 'error' => $e->getMessage()]
			);
			return false;
		}

		if ($denial !== null) {
			return false;
		}

		$entries = $this->permissionHandler->getAuthorizedGroups(authorization: $authorization, action: self::FALLBACK_ACTION);
		foreach ($entries as $entry) {
			if (is_array($entry) === true
				&& empty($entry['match']) === false
				&& $this->isPrincipalOf(entry: $entry, userId: $userId) === true
			) {
				return true;
			}
		}

		return false;
	}//end holdsReadRowGrant()

	/**
	 * Whether a rule entry names the principal: by group (public, authenticated or a membership) or by user.
	 *
	 * @param array<string, mixed> $entry  The rule entry.
	 * @param string               $userId The principal.
	 *
	 * @return bool True when the entry is about them.
	 */
	private function isPrincipalOf(array $entry, string $userId): bool {
		if (($entry['user'] ?? null) === $userId) {
			return true;
		}

		$group = ($entry['group'] ?? null);
		if (is_string($group) === false || $group === '') {
			return false;
		}

		return $group === self::PUBLIC_PRINCIPAL
			|| $group === self::AUTHENTICATED_PRINCIPAL
			|| $this->groupManager->isInGroup($userId, $group) === true;
	}//end isPrincipalOf()

	/**
	 * The refusal for a caller without a session, or null when the public may export.
	 *
	 * The public principal may export a schema only when its effective export
	 * grant names `public`: the `export` list when the schema declares one,
	 * otherwise the `read` list, the same fallback a signed-in caller gets. A
	 * schema with no such grant, or one whose authorization cannot be read,
	 * answers 401 `not-public`, so a visitor learns they need an account and
	 * not that the schema exists privately.
	 *
	 * @param Schema $schema The schema being exported.
	 *
	 * @return ExportRefusedException|null The refusal, or null when the public may export.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function refusalForAnonymous(Schema $schema): ?ExportRefusedException {
		$authorization = null;
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $schema);
		} catch (Throwable $e) {
			// An unreadable rule refuses: nothing here is a grant.
			$this->logger->warning(
				message: '[ExportRight] Authorization unresolvable, refusing the anonymous export',
				context: ['schema' => $schema->getId(), 'error' => $e->getMessage()]
			);
		}

		$action = self::FALLBACK_ACTION;
		if (is_array($authorization) === true && is_array($authorization[self::ACTION] ?? null) === true) {
			$action = self::ACTION;
		}

		if (self::grantNamesPublic(grant: ($authorization[$action] ?? null)) === true) {
			return null;
		}

		return new ExportRefusedException(
			rule: 'not-public',
			reason: 'Exporting this schema requires an account.',
			statusCode: 401,
			context: ['evaluated' => $action]
		);
	}//end refusalForAnonymous()

	/**
	 * Whether a grant list names the `public` principal, as a name or a rule entry.
	 *
	 * @param mixed $grant The list of an authorization verb.
	 *
	 * @return bool True when `public` is in it.
	 */
	private static function grantNamesPublic(mixed $grant): bool {
		if (is_array($grant) === false) {
			return false;
		}

		foreach ($grant as $entry) {
			if ($entry === self::PUBLIC_PRINCIPAL
				|| (is_array($entry) === true && ($entry['group'] ?? null) === self::PUBLIC_PRINCIPAL)
			) {
				return true;
			}
		}

		return false;
	}//end grantNamesPublic()

	/**
	 * Whether a principal sees every export run, or only their own.
	 *
	 * @param string $userId The principal reading the exports area.
	 *
	 * @return bool True when every run is in scope.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-exports-area-lists-the-runs
	 */
	public function seesEveryExportRun(string $userId): bool {
		// The same bypass refusalForUid() grants: an administrator may export
		// any schema, so they may see every export that was made. Answered
		// HERE so the exports area has no scope rule of its own to drift.
		return ($this->groupManager->isAdmin($userId) === true);
	}//end seesEveryExportRun()

	/**
	 * The refusal for a named principal, or null when they may export.
	 *
	 * The scheduled runner and the whole-set job both act as an owner who is not
	 * the caller, so the uid is a parameter rather than a session read. A verb
	 * that only held on the interactive path would be the hidden-button control
	 * this change exists to replace.
	 *
	 * A named object is what a row grant (a rule with a `match` condition) is
	 * evaluated against. Without one, such a grant cannot be decided and
	 * refuses: a schema-level export of every row stays with the holders of an
	 * unconditional grant.
	 *
	 * @param Schema|null       $schema The schema being exported, when it resolves.
	 * @param string            $userId The principal the export runs as.
	 * @param ObjectEntity|null $object The one object the export is about, when there is one.
	 *
	 * @return ExportRefusedException|null The refusal, or null when allowed.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 * @spec openspec/changes/archive/2026-12-07-export-row-grants-for-a-named-object/specs/authorization-rbac/spec.md
	 */
	public function refusalForUid(?Schema $schema, string $userId, ?ObjectEntity $object = null): ?ExportRefusedException {
		if ($this->groupManager->isAdmin($userId) === true) {
			return null;
		}

		if ($schema === null) {
			// A register-wide export with no single schema is checked per schema
			// by its caller. Reaching here with nothing to read means the rule
			// cannot be read, and an unreadable rule refuses.
			return new ExportRefusedException(
				rule: 'schema-unresolvable',
				reason: 'The schema cannot be resolved, so the right to export cannot be read. '
					. 'An unreadable rule refuses.',
				statusCode: 403
			);
		}

		return $this->refusalUnlessHeld(schema: $schema, userId: $userId, object: $object);
	}//end refusalForUid()

	/**
	 * Whether the schema's authorization block names the export verb.
	 *
	 * A block that cannot be resolved counts as not declaring it, so the export
	 * falls back to `read` rather than refusing a caller whose read already
	 * worked. The fallback is the safe side here precisely because `read` is
	 * itself enforced: nothing widens, one grant simply stands in for two.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when an administrator has written the export key.
	 */
	private function declaresExport(Schema $schema): bool {
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $schema);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ExportRight] Authorization unresolvable, falling back to the read grant',
				context: ['schema' => $schema->getId(), 'error' => $e->getMessage()]
			);
			return false;
		}

		if ($authorization === null || isset($authorization[self::ACTION]) === false) {
			return false;
		}

		return is_array($authorization[self::ACTION]);
	}//end declaresExport()

	/**
	 * The refusal when the principal does not hold the verb this schema asks for.
	 *
	 * A check that throws refuses: an unreadable verdict is not a grant.
	 *
	 * @param Schema            $schema The schema.
	 * @param string            $userId The principal the export runs as.
	 * @param ObjectEntity|null $object The object a row grant is evaluated against, when there is one.
	 *
	 * @return ExportRefusedException|null The refusal, or null when they hold it.
	 */
	private function refusalUnlessHeld(Schema $schema, string $userId, ?ObjectEntity $object): ?ExportRefusedException {
		$action = self::ACTION;
		if ($this->declaresExport(schema: $schema) === false) {
			// Nobody has narrowed the verb on this schema yet, so it is held
			// wherever `read` is held. See design D-2.
			$action = self::FALLBACK_ACTION;
		}

		try {
			$held = $this->permissionHandler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: $action))
					->askedBy(userId: $userId, objectOwner: $object?->getOwner())
					->about(object: $object, register: null),
				_rbac: true
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ExportRight] Permission check failed, refusing the export',
				context: ['schema' => $schema->getId(), 'error' => $e->getMessage()]
			);
			$held = false;
		}

		if ($held === true) {
			return null;
		}

		return new ExportRefusedException(
			rule: 'export-right-missing',
			reason: 'User ' . $userId . ' does not hold the export right on schema '
				. ($schema->getSlug() ?? (string)$schema->getId())
				. '. Reading this schema and taking its data off the instance are separate grants.',
			statusCode: 403,
			context: [
				'schema' => ($schema->getSlug() ?? (string)$schema->getId()),
				'evaluated' => $action,
			]
		);
	}//end refusalUnlessHeld()
}//end class
