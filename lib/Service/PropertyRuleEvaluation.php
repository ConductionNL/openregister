<?php

/**
 * PropertyRuleEvaluation: whether a property's rules for one action admit the current user.
 *
 * Split from the property RBAC handler, which picks the rules for an action and asks this class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Psr\Log\LoggerInterface;

/**
 * Evaluates a property's rules for one action against the current user: an
 * empty rule list has no opinion, an administrator passes, and otherwise any
 * group rule (with its optional match conditions) the user qualifies for grants.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
final class PropertyRuleEvaluation {
	/**
	 * The state-hidden reader, once built.
	 *
	 * @var StateHiddenProperties|null
	 */
	private ?StateHiddenProperties $hidden = null;

	/**
	 * Constructor.
	 *
	 * @param PropertyRbacCaller $caller The user session and the group manager.
	 * @param PropertyRbacRules  $rules  The condition matcher.
	 * @param LoggerInterface    $logger Logger for a rule of an unknown shape.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PropertyRbacCaller $caller,
		private readonly PropertyRbacRules $rules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The reader of the lifecycle state's `hidden` rule, built on first use.
	 *
	 * @return StateHiddenProperties
	 */
	public function stateHidden(): StateHiddenProperties {
		if ($this->hidden === null) {
			$this->hidden = new StateHiddenProperties(rules: $this->rules, logger: $this->logger);
		}

		return $this->hidden;
	}//end stateHidden()

	/**
	 * Check if the current user has access under a property's rules for one action
	 *
	 * @param mixed                 $rules   The rules for the action; empty means no opinion.
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return bool True if user has access
	 */
	public function grants(mixed $rules, PropertyAccessRequest $request): bool {

		// 🔴 "ACCESSIBLE" WAS THE WRONG WORD, AND IT READ AS A FAIL-OPEN.
		//
		// This returns true meaning "this layer has no opinion", NOT "anyone may
		// do it". A property block is a NARROWING on top of the object cascade,
		// so an action it does not name falls through to the object's own rules,
		// which still have to pass. The schema cascade is the opposite kind of
		// declaration: it is the last word, so `MagicRbacHandler::hasPermission()`
		// returns FALSE on an empty list, denied, because there is nothing left
		// to fall through to.
		//
		// 🔑 SO THE SAME LITERAL MEANS DIFFERENT THINGS IN THE TWO LAYERS, AND
		// THAT IS CORRECT RATHER THAN A BUG TO HARMONISE. Making this one
		// fail-closed would not tighten a leak; it would make every action a
		// property block does not name UNWRITABLE, and measured across the
		// installed fleet on 2026-09-18 there are 8 property-level blocks and
		// ALL 8 ARE PARTIAL. Not one names all four actions. A naive
		// harmonisation would break every one of them, in decidiq and stackiq.
		//
		// 🔴 WHAT IS GENUINELY SHARP HERE, and is NOT fixed by this comment: a
		// property that restricts `read` and says nothing about `update` can be
		// WRITTEN by anyone who may write the object, including somebody who may
		// not read it. `stackiq organization.contactpersonen` is exactly that
		// shape today. That is a blind write, not a disclosure, so it is left as
		// a declaration each schema author must make deliberately rather than
		// something this layer guesses at.
		if (empty($rules) === true) {
			return true;
		}

		$request = $this->forCurrentUser(request: $request);

		// Admin users bypass all checks.
		if ($request->isAdmin() === true) {
			return true;
		}

		foreach ($rules as $rule) {
			if ($this->checkRule(rule: $rule, request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end grants()

	/**
	 * The request for the user of this session.
	 *
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return PropertyAccessRequest The request with the user, their groups and Nextcloud's administrator verdict
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function forCurrentUser(PropertyAccessRequest $request): PropertyAccessRequest {
		$user = $this->caller->userSession->getUser();
		$userGroups = [];
		if ($user !== null) {
			$userGroups = $this->caller->groupManager->getUserGroupIds($user);
		}

		return $request->withUser(
			userId: $user?->getUID(),
			userGroups: $userGroups,
			administrator: $this->caller->isAdministrator(user: $user)
		);
	}//end forCurrentUser()

	/**
	 * Check if a single rule grants access
	 *
	 * @param mixed                 $rule    Authorization rule
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if rule grants access
	 */
	private function checkRule(mixed $rule, PropertyAccessRequest $request): bool {
		// Simple rule: just a group name string.
		if (is_string($rule) === true) {
			return $request->qualifiesFor(group: $rule);
		}

		// Conditional rule: object with 'group' and optional 'match'.
		if (is_array($rule) === true && isset($rule['group']) === true) {
			return $this->checkConditionalRule(rule: $rule, request: $request);
		}

		// Invalid rule format.
		$this->logger->warning(
			message: PropertyRbacRules::LOG_TAG . ' Invalid rule format',
			context: ['file' => __FILE__, 'line' => __LINE__, 'rule' => $rule]
		);
		return false;
	}//end checkRule()

	/**
	 * Check a conditional rule with match criteria
	 *
	 * @param array                 $rule    Rule with 'group' and optional 'match'
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if rule grants access
	 */
	private function checkConditionalRule(array $rule, PropertyAccessRequest $request): bool {
		$group = $rule['group'];
		$match = $rule['match'] ?? null;

		// If user doesn't qualify for the group, this rule doesn't apply.
		if ($request->qualifiesFor(group: $group) === false) {
			return false;
		}

		// If no match conditions, user has access via this rule.
		if ($match === null || empty($match) === true) {
			return true;
		}

		return $this->objectMatches(match: $match, request: $request);
	}//end checkConditionalRule()

	/**
	 * Whether the object meets a rule's match conditions.
	 *
	 * @param mixed                 $match   The rule's non-empty match conditions
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if the conditions hold
	 */
	private function objectMatches(mixed $match, PropertyAccessRequest $request): bool {
		// For creates, skip organisation matching since there's no existing object.
		// Other match conditions still apply.
		if ($request->isCreate === true) {
			$match = $this->rules->conditionMatcher->filterOrganisationMatchForCreate(match: $match);
			if (empty($match) === true) {
				return true;
			}
		}

		// Check if object matches all conditions.
		return $this->rules->conditionMatcher->objectMatchesConditions(object: $request->object, match: $match);
	}//end objectMatches()
}//end class
