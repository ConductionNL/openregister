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

use OCA\OpenRegister\Kernel\Contracts\Core\ConditionMatcherInterface;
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
	 * The prefix of every log line the property RBAC classes write.
	 *
	 * @var string
	 */
	public const LOG_TAG = '[PropertyRbacHandler]';

	/**
	 * Reads the property authorization declarations of a schema.
	 *
	 * @var PropertyAuthorization
	 */
	public readonly PropertyAuthorization $authorizations;

	/**
	 * The write-only rules built for the last logger asked for.
	 *
	 * @var PropertyWriteOnlyRules|null
	 */
	private ?PropertyWriteOnlyRules $writeOnlyFor = null;

	/**
	 * The logger the cached write-only rules were built with.
	 *
	 * @var LoggerInterface|null
	 */
	private ?LoggerInterface $writeOnlyLogger = null;

	/**
	 * Bundle the services.
	 *
	 * @param ConditionMatcherInterface $conditionMatcher Condition matcher for match expressions.
	 * @param FieldRulesSourceInterface $stateFieldRules  Resolver for the lifecycle state's field rules.
	 */
	public function __construct(
		public readonly ConditionMatcherInterface $conditionMatcher,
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
		if ($this->writeOnlyFor === null || $this->writeOnlyLogger !== $logger) {
			$this->writeOnlyLogger = $logger;
			$this->writeOnlyFor    = new PropertyWriteOnlyRules(paths: new WriteOnlyPathWalker(logger: $logger), logger: $logger);
		}

		return $this->writeOnlyFor;
	}//end writeOnly()
}//end class
