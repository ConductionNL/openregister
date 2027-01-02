<?php

/**
 * The `read` requests a reader holds against one object, one per principal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Object\GroupRuleEntries;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;

/**
 * Judges, for {@see ReadRuleResolver}, whether one rule entry admits the reader through any
 * principal the reader holds. Each entry is judged by {@see GroupRuleEntries}, the same
 * per-entry matcher the permission check uses.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleRequests {

	private const ACTION = 'read';

	/**
	 * One `read` request per principal of the caller; empty until {@see self::forBlock()}.
	 *
	 * @var list<GroupRuleRequest>
	 */
	private array $requests = [];

	/**
	 * The per-entry matcher; null until {@see self::forBlock()}.
	 *
	 * @var GroupRuleEntries|null
	 */
	private ?GroupRuleEntries $matcher = null;

	/**
	 * Constructor.
	 *
	 * @param ReadRuleCaller        $caller The reader and their groups.
	 * @param ObjectEntityInterface $object The object read.
	 */
	public function __construct(
		private readonly ReadRuleCaller $caller,
		private readonly ObjectEntityInterface $object,
	) {
	}//end __construct()

	/**
	 * These requests against one authorization block, judged with the shared `match` evaluator.
	 *
	 * @param array<string, mixed> $authorization    The block the entries belong to.
	 * @param ConditionMatcherInterface $conditionMatcher The shared `match` evaluator.
	 *
	 * @return self A copy holding one request per principal, in principal order.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function forBlock(array $authorization, ConditionMatcherInterface $conditionMatcher): self {
		$judged          = clone $this;
		$judged->matcher = new GroupRuleEntries(conditionMatcher: $conditionMatcher);
		foreach ($this->caller->principals() as $principal) {
			$judged->requests[] = (new GroupRuleRequest(authorization: $authorization, action: self::ACTION))
				->forGroup(groupId: $principal, userGroup: null)
				->forUser(userId: $this->caller->userId, objectOwner: $this->object->getOwner())
				->onObject(data: $this->matchEnvelope(), organisation: $this->object->getOrganisation());
		}

		return $judged;
	}//end forBlock()

	/**
	 * Whether one entry admits the caller through any principal the caller holds.
	 *
	 * @param array<mixed>|string $entry The rule entry.
	 *
	 * @return bool True when the entry admits the caller; false before {@see self::forBlock()}.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function admits(array|string $entry): bool {
		foreach ($this->requests as $request) {
			if ($this->matcher?->grants(entry: $entry, request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end admits()

	/**
	 * Whether the caller reads without a rule: an administrator, or the object's owner.
	 *
	 * @return bool True for a bypass; false for a caller who is not signed in.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function bypassesRules(): bool {
		if ($this->caller->userId === null) {
			return false;
		}

		return $this->caller->isAdministrator() === true || $this->object->getOwner() === $this->caller->userId;
	}//end bypassesRules()

	/**
	 * The data a `match` clause reads: the entity's own envelope, as the permission check builds it.
	 *
	 * @return array<string, mixed>
	 */
	private function matchEnvelope(): array {
		if ($this->object instanceof ObjectEntity) {
			return $this->object->getMatchEnvelope();
		}

		return $this->object->getObject();
	}//end matchEnvelope()
}//end class
