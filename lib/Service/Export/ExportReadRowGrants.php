<?php

/**
 * ExportReadRowGrants — whether a principal holds a row grant on `read`.
 *
 * A list export on the `read` fallback lets through a caller whose only
 * matching read grant is a row grant (a rule with a `match` condition),
 * because the export then reads its rows with that same filter. This class
 * answers only whether such a grant is held; which rows it selects is
 * decided by the export's RBAC-filtered row read.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Configuration\ExportRightInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a schema's `read` rule for a row grant the principal holds.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
class ExportReadRowGrants {
	/**
	 * Wire the RBAC collaborators.
	 *
	 * @param ObjectAccessInterface $permissionHandler Canonical RBAC verdict.
	 * @param IGroupManager         $groupManager      Group membership.
	 * @param LoggerInterface       $logger            PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the principal holds a row grant on `read` that no enforced deny removes.
	 *
	 * A row grant is a `read` entry with a non-empty `match` whose principal
	 * the caller is: `public`, `authenticated`, a group they are in, or a
	 * user override naming them. An unreadable rule or a deny check that
	 * throws holds nothing.
	 *
	 * @param Schema $schema The schema.
	 * @param string $userId The principal.
	 *
	 * @return bool True when such a grant is held.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function heldBy(Schema $schema, string $userId): bool {
		foreach ($this->undeniedReadEntries(schema: $schema, userId: $userId) as $entry) {
			if ($this->isRowGrantOf(entry: $entry, userId: $userId) === true) {
				return true;
			}
		}

		return false;
	}//end heldBy()

	/**
	 * The schema's `read` entries, or none when an enforced deny on `read`
	 * applies to the principal or the rule cannot be read.
	 *
	 * @param Schema $schema The schema.
	 * @param string $userId The principal.
	 *
	 * @return array<int|string, mixed> The `read` entries.
	 */
	private function undeniedReadEntries(Schema $schema, string $userId): array {
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $schema);
			$denial        = $this->readDenial(authorization: $authorization, schema: $schema, userId: $userId);
		} catch (Throwable $e) {
			return $this->unreadableGrant(schema: $schema, error: $e);
		}

		if ($denial !== null) {
			return [];
		}

		return $this->permissionHandler->getAuthorizedGroups(authorization: $authorization, action: ExportRightInterface::FALLBACK_ACTION);
	}//end undeniedReadEntries()

	/**
	 * The enforced deny on `read` that applies to the principal for the list export, if any.
	 *
	 * @param array<string, mixed>|null $authorization The schema's resolved authorization rules.
	 * @param Schema                    $schema        The schema.
	 * @param string                    $userId        The principal.
	 *
	 * @return array<string, mixed>|null The denial, or null when none applies.
	 *
	 * @spec exclude Extracted from undeniedReadEntries() to keep the unit small; no behaviour of its own.
	 */
	private function readDenial(?array $authorization, Schema $schema, string $userId): ?array {
		return $this->permissionHandler->enforcedDenialFor(
			question: (new DenialQuestion(authorization: $authorization, action: ExportRightInterface::FALLBACK_ACTION))->about(principals: [], object: null),
			userId: $userId,
			context: ['schemaId' => $schema->getId(), 'path' => 'export']
		);
	}//end readDenial()

	/**
	 * No entries, after logging that the schema's row grant could not be read, so the list export is refused.
	 *
	 * @param Schema    $schema The schema.
	 * @param Throwable $error  Why the rule could not be read.
	 *
	 * @return array<int|string, mixed> Always empty.
	 *
	 * @spec exclude Extracted from undeniedReadEntries() to keep the unit small; no behaviour of its own.
	 */
	private function unreadableGrant(Schema $schema, Throwable $error): array {
		$this->logger->warning(
			message: '[ExportRight] Row grant unreadable, refusing the list export',
			context: ['schema' => $schema->getId(), 'error' => $error->getMessage()]
		);
		return [];
	}//end unreadableGrant()

	/**
	 * Whether a rule entry is a row grant (a non-empty `match`) about the principal.
	 *
	 * @param mixed  $entry  The rule entry.
	 * @param string $userId The principal.
	 *
	 * @return bool True when it is their row grant.
	 */
	private function isRowGrantOf(mixed $entry, string $userId): bool {
		return is_array($entry) === true
			&& empty($entry['match']) === false
			&& $this->isPrincipalOf(entry: $entry, userId: $userId) === true;
	}//end isRowGrantOf()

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

		return $this->isGroupOf(group: ($entry['group'] ?? null), userId: $userId);
	}//end isPrincipalOf()

	/**
	 * Whether a rule entry's group takes in the principal: public,
	 * authenticated, or a group they are a member of.
	 *
	 * @param mixed  $group  The entry's group.
	 * @param string $userId The principal.
	 *
	 * @return bool True when the group takes them in.
	 */
	private function isGroupOf(mixed $group, string $userId): bool {
		if (is_string($group) === false || $group === '') {
			return false;
		}

		if (in_array($group, [ExportRightServiceInterface::PUBLIC_PRINCIPAL, ExportRightServiceInterface::AUTHENTICATED_PRINCIPAL], true) === true) {
			return true;
		}

		return $this->groupManager->isInGroup($userId, $group) === true;
	}//end isGroupOf()
}//end class
