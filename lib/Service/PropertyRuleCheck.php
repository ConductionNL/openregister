<?php

/**
 * PropertyRuleCheck: whether the caller passes a property's read or update rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use Psr\Log\LoggerInterface;

/**
 * Judges the signed-in caller against the group and conditional rules a property's authorization block declares.
 *
 * Split out of PropertyRbacHandler, which answers canReadProperty() and canUpdateProperty() with it.
 */
class PropertyRuleCheck {

	/**
	 * Constructor.
	 *
	 * @param PropertyRbacCaller $caller The user session and the group manager.
	 * @param PropertyRbacRules  $rules  The condition matcher.
	 * @param LoggerInterface    $logger Logs a rule in an unknown format.
	 */
	public function __construct(
		private readonly PropertyRbacCaller $caller,
		private readonly PropertyRbacRules $rules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the caller may read a property of this object.
	 *
	 * @param SchemaProperty        $property The schema and the property.
	 * @param PropertyAccessRequest $request  The object, and whether this is a create.
	 *
	 * @return bool True when no read rule narrows it or the caller passes one.
	 */
	public function mayRead(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->checkPropertyAccess(
			rules: $this->actionRules(schema: $property->schema, property: $property->name)['read'] ?? [],
			request: $request
		);
	}//end mayRead()

	/**
	 * Whether the caller may update a property of this object.
	 *
	 * @param SchemaProperty        $property The schema and the property.
	 * @param PropertyAccessRequest $request  The object, and whether this is a create.
	 *
	 * @return bool True when no update rule narrows it or the caller passes one.
	 */
	public function mayUpdate(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->checkPropertyAccess(
			rules: $this->actionRules(schema: $property->schema, property: $property->name)['update'] ?? [],
			request: $request
		);
	}//end mayUpdate()

	/**
	 * Whether the caller could read a property of some object, before any object is known.
	 *
	 * @param Schema $schema   The schema.
	 * @param string $property The property.
	 *
	 * @return bool True when a read rule could admit the caller.
	 */
	public function couldRead(Schema $schema, string $property): bool {
		$rules = $this->actionRules(schema: $schema, property: $property)['read'] ?? [];
		if (empty($rules) === true) {
			return true;
		}

		$request = $this->forCurrentUser(request: new PropertyAccessRequest(object: []));
		if ($request->isAdmin() === true) {
			return true;
		}

		$groups = array_filter(array_map($this->ruleGroup(...), $rules), is_string(...));

		return array_filter($groups, $request->qualifiesFor(...)) !== [];
	}//end couldRead()

	/**
	 * Whether the signed-in user is an administrator.
	 *
	 * @return bool True for an administrator.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function isAdmin(): bool {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user);
	}//end isAdmin()

	/**
	 * The group a read rule names.
	 *
	 * @param mixed $rule Authorization rule
	 *
	 * @return mixed The group, or null for a rule without one
	 */
	private function ruleGroup(mixed $rule): mixed {
		if (is_array($rule) === true) {
			return ($rule['group'] ?? null);
		}

		return $rule;
	}//end ruleGroup()

	/**
	 * A property's authorization block, by action; empty when none is defined,
	 * in which case the property follows the object-level rules.
	 *
	 * @param Schema $schema   Schema containing property definition
	 * @param string $property Property name
	 *
	 * @return array<string, mixed> Rules per action.
	 */
	private function actionRules(Schema $schema, string $property): array {
		return (new PropertyAuthorization())->forProperty(properties: $schema->getProperties(), propertyName: $property) ?? [];
	}//end actionRules()

	/**
	 * Check if the current user has access under a property's rules for one action
	 *
	 * @param mixed                 $rules   The rules for the action; empty means no opinion.
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return bool True if user has access
	 */
	private function checkPropertyAccess(mixed $rules, PropertyAccessRequest $request): bool {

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
	}//end checkPropertyAccess()

	/**
	 * The request for the user of this session.
	 *
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return PropertyAccessRequest The request with the user, their groups and Nextcloud's administrator verdict
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function forCurrentUser(PropertyAccessRequest $request): PropertyAccessRequest {
		$user = $this->caller->userSession->getUser();
		$userGroups = [];
		if ($user !== null) {
			$userGroups = $this->caller->groupManager->getUserGroupIds($user);
		}

		return $request->withUser(
			userId: $user?->getUID(),
			userGroups: $userGroups,
			administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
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
			message: '[PropertyRbacHandler] Invalid rule format',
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
