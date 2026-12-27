<?php

/**
 * Runs an audit-trail step: resolves the acting identity, reads each item's
 * object trail as that identity and puts the result on the item.
 *
 * Split from AuditTrailNode, which keeps the palette entry, the config form and
 * the config refusals.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use RuntimeException;
use Throwable;

/**
 * Reads an object's audit trail, or one entry of it, onto each item, as the run's acting identity.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
final class AuditTrailReader
{

	/**
	 * Where the trail lands when the step names no `output`.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTPUT_KEY = 'auditTrail';

	/**
	 * Renders the target from an item and shapes each entry.
	 *
	 * @var AuditTrailRendering
	 */
	private readonly AuditTrailRendering $rendering;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects     Object reads (RBAC-enforcing) and the audit-trail read.
	 * @param IUserManager              $userManager Resolves the acting identity.
	 * @param IL10N                     $l10n        Translations for the failures.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly IUserManager $userManager,
		private readonly IL10N $l10n,
	) {
		$this->rendering = new AuditTrailRendering(l10n: $l10n);
	}//end __construct()

	/**
	 * Read the trail for every item of a validated, non-empty call.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with the trail (or the one entry) added.
	 *
	 * @throws RuntimeException When the run has no usable acting identity, or the object or entry does not resolve.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md
	 */
	public function read(FlowNodeCall $call): array {
		$owner  = $this->resolveOwner(context: $call->context);
		$output = $this->outputKey(config: $call->config);

		$out = [];
		foreach ($call->items as $index => $item) {
			$json          = (array)($item[FlowItems::JSON] ?? []);
			$json[$output] = $this->trailFor(
				owner: $owner,
				target: $this->rendering->target(config: $call->config, json: $json)
			);
			$out[]         = FlowItems::item(
				json: $json,
				options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: (int)$index)
			);
		}

		return $out;
	}//end readTrails()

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
	 */
	private function trailFor(IUser $owner, AuditTrailTarget $target): array {
		$entries = $this->readEntries(owner: $owner, target: $target);
		if ($target->entry === null) {
			return $entries;
		}

		if (count($entries) !== 1) {
			throw new RuntimeException(
				$this->l10n->t('Object "%s" has no audit-trail entry "%s".', [$target->object, $target->entry])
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

		return array_values(array_map(fn ($log): array => $this->rendering->record(log: $log), (array)$logs));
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
			$this->l10n->t('The audit-trail step could not read object "%s": %s', [$object, $cause->getMessage()]),
			0,
			$cause
		);
	}//end unreadable()

	/**
	 * The item key the result lands under.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return string The key.
	 */
	private function outputKey(array $config): string {
		$key = trim((string)($config['output'] ?? ''));
		if ($key === '') {
			return self::DEFAULT_OUTPUT_KEY;
		}

		return $key;
	}//end outputKey()

	/**
	 * The run's acting identity, whose rights bound the read.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The acting identity.
	 *
	 * @throws RuntimeException When the run names no usable, enabled account.
	 */
	private function resolveOwner(array $context): IUser {
		$uid  = $this->runAsUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null || $user->isEnabled() === false) {
			throw new RuntimeException(
				$this->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not an enabled user account; the audit-trail read is refused.',
					[$uid]
				)
			);
		}

		return $user;
	}//end resolveOwner()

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
				$this->l10n->t('This flow run has no acting identity (runAs); an audit-trail read must be attributable.')
			);
		}

		return trim($uid);
	}//end runAsUid()
}//end class
