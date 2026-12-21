<?php

/**
 * Reads an object's audit trail as a flow run's acting identity.
 *
 * The read half of the audit-trail step: who the run acts as, the RBAC-enforcing
 * object read that resolves the uuid, and the trail or one entry of it as plain
 * records. An object or entry that does not resolve fails the step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * The audit-trail read of an object, bounded by the run's acting identity.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
class AuditTrailReader
{

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects      Object reads (RBAC-enforcing) and the audit-trail read.
	 * @param IUserManager              $userManager  Resolves the acting identity.
	 * @param FlowNodePresentation      $presentation Translations for the refusals.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserManager $userManager,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * The run's acting identity, whose rights bound the read.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The acting identity.
	 *
	 * @throws RuntimeException When the run names no usable, enabled account.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function owner(array $context): IUser {
		$uid  = $this->runAsUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not an enabled user account; the audit-trail read is refused.',
					[$uid]
				)
			);
		}

		return $user;
	}//end owner()

	/**
	 * The uid the run acts as, trimmed.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run names no acting identity.
	 */
	private function runAsUid(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t('This flow run has no acting identity (runAs); an audit-trail read must be attributable.')
			);
		}

		return trim($uid);
	}//end runAsUid()

	/**
	 * The trail of one object, or one entry of it, read as the acting identity.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and, optionally, the one entry.
	 *
	 * @return array The trail as a list of entries, or the one entry.
	 *
	 * @throws RuntimeException When the object cannot be read or the entry does not exist.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function trailFor(IUser $owner, AuditTrailTarget $target): array {
		$entries = $this->readEntries(owner: $owner, target: $target);
		if ($target->entry === null) {
			return $entries;
		}

		if (count($entries) !== 1) {
			throw new RuntimeException(
				$this->presentation->l10n->t('Object "%s" has no audit-trail entry "%s".', [$target->object, $target->entry])
			);
		}

		return $entries[0];
	}//end trailFor()

	/**
	 * The object's trail entries, as plain records, read as the acting identity.
	 *
	 * The object is read through the RBAC-enforcing find first: the trail read
	 * itself does not check access, so without this a flow could read the
	 * history of an object its acting identity may not see.
	 *
	 * @param IUser            $owner  The acting identity.
	 * @param AuditTrailTarget $target The object and the entry filter.
	 *
	 * @return array<int, array> The entries.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function readEntries(IUser $owner, AuditTrailTarget $target): array {
		try {
			$logs = $this->objects->runAs(
				$owner,
				function () use ($target): array {
					// A lookup, not a person opening the record: read without an audit row.
					$found = $this->objects->findSilent(id: $target->object);

					return $this->objects->getLogs(uuid: (string)$found->getUuid(), filters: $target->filters());
				}
			);
		} catch (Throwable $e) {
			throw $this->unreadable(object: $target->object, cause: $e);
		}

		return array_values(array_map(static fn ($log): array => self::plain(log: $log), (array)$logs));
	}//end readEntries()

	/**
	 * The failure for an object whose trail could not be read.
	 *
	 * @param string    $object The object uuid or id.
	 * @param Throwable $cause  Why the read failed.
	 *
	 * @return RuntimeException The failure.
	 */
	private function unreadable(string $object, Throwable $cause): RuntimeException {
		return new RuntimeException(
			$this->presentation->l10n->t('The audit-trail step could not read object "%s": %s', [$object, $cause->getMessage()]),
			0,
			$cause
		);
	}//end unreadable()

	/**
	 * One audit-trail entry as a plain record.
	 *
	 * @param mixed $log The entry as the read returned it.
	 *
	 * @return array The record.
	 */
	private static function plain(mixed $log): array {
		if ($log instanceof JsonSerializable) {
			return (array)$log->jsonSerialize();
		}

		return (array)$log;
	}//end plain()
}//end class
