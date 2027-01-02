<?php

/**
 * Which of a schema's read rules let the caller see an object.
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
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleMatch;
use OCA\OpenRegister\Kernel\Contracts\ReadRuleResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;

/**
 * Names the first entry of the schema's `read` list the caller matched.
 *
 * Runs after the read was allowed, for the read audit entry only: it never grants or
 * refuses anything. Each entry is judged by {@see ReadRuleRequests}, through the same per-entry
 * matcher the permission check uses, so the named rule is one the check could have
 * granted on. No rule mediated the read, and none is named, for an administrator, the
 * object's owner, or a schema without read rules (or one opting in with `public: true`).
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */
final class ReadRuleResolver implements ReadRuleResolverInterface {

	/**
	 * Constructor.
	 *
	 * @param ReadRuleSchemaBlocks      $blocks           Loads the read-rule block of the object's schema.
	 * @param ReadRuleCallers           $callers          The signed-in reader, their groups and administrator flag.
	 * @param ConditionMatcherInterface $conditionMatcher The shared `match` evaluator.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function __construct(
		private readonly ReadRuleSchemaBlocks $blocks,
		private readonly ReadRuleCallers $callers,
		private readonly ConditionMatcherInterface $conditionMatcher,
	) {
	}//end __construct()

	/**
	 * The rule that let the signed-in caller read the object, or null when no rule mediated it.
	 *
	 * Fail-soft: a schema that cannot be loaded names no rule rather than failing the read.
	 *
	 * @param ObjectEntityInterface $object The object that was read.
	 *
	 * @return ReadRuleMatch|null The rule, or null.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	#[\Override]
	public function resolve(ObjectEntityInterface $object): ?ReadRuleMatch {
		$block = $this->blocks->of(object: $object);
		if ($block === null) {
			return null;
		}

		return $this->matchFor(block: $block, requests: new ReadRuleRequests(caller: $this->callers->current(), object: $object));
	}//end resolve()

	/**
	 * The first `read` entry of a block that admits the requests' caller to their object.
	 *
	 * @param ReadRuleBlock    $block    The schema's read rules and version.
	 * @param ReadRuleRequests $requests The reader and the object read, not yet judged.
	 *
	 * @return ReadRuleMatch|null The rule, or null when none mediated the read.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function matchFor(ReadRuleBlock $block, ReadRuleRequests $requests): ?ReadRuleMatch {
		if ($requests->bypassesRules() === true || $block->ruleEntries() === []) {
			return null;
		}

		$judged = $requests->forBlock(authorization: (array)$block->authorization, conditionMatcher: $this->conditionMatcher);
		return $block->firstAdmitting(requests: $judged);
	}//end matchFor()
}//end class
