<?php

/**
 * OpenRegister PropertyRbacRules
 *
 * What a property-level RBAC verdict is decided by: the condition matcher for
 * `match` expressions and the resolver of the lifecycle state's field rules.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker;
use Psr\Log\LoggerInterface;

/**
 * The rule collaborators of PropertyRbacHandler, wired by DI autowiring.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
final class PropertyRbacRules {
	/**
	 * Reads the property authorization declarations of a schema.
	 *
	 * @var PropertyAuthorization
	 */
	public readonly PropertyAuthorization $authorizations;

	/**
	 * Bundle the services.
	 *
	 * @param ConditionMatcher          $conditionMatcher Condition matcher for match expressions.
	 * @param FieldRulesSourceInterface $stateFieldRules  Resolver for the lifecycle state's field rules.
	 */
	public function __construct(
		public readonly ConditionMatcher $conditionMatcher,
		public readonly FieldRulesSourceInterface $stateFieldRules,
	) {
		$this->authorizations = new PropertyAuthorization();
	}//end __construct()

	/**
	 * The write-only half of the rules, logging to the given logger.
	 *
	 * @param LoggerInterface $logger Logger for a stripped write-only property.
	 *
	 * @return PropertyWriteOnlyRules
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	public function writeOnly(LoggerInterface $logger): PropertyWriteOnlyRules {
		return new PropertyWriteOnlyRules(paths: new WriteOnlyPathWalker(logger: $logger), logger: $logger);
	}//end writeOnly()
}//end class
