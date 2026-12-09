<?php

/**
 * OpenRegister WriteRuleRefusedException
 *
 * The update refused because it changed a `readOnly` or an `immutable`
 * property, carrying which property broke which rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * A ValidationException whose refusal an app can read without parsing the message.
 *
 * It stays a ValidationException, so every handler that answers one (the
 * object API's 400) is unchanged. An app that wants to answer its own way, for
 * example a 409 for a signed decision whose successor pointer is written
 * twice, reads `getViolations()` instead of the text.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-write-rule-names-its-property-and-rule
 */
class WriteRuleRefusedException extends ValidationException {

	/**
	 * The rule a `readOnly` property breaks.
	 */
	public const RULE_READ_ONLY = 'readOnly';

	/**
	 * The rule an `immutable` property breaks.
	 */
	public const RULE_IMMUTABLE = 'immutable';

	/**
	 * The rule an `x-openregister-system-owned` property breaks when an API client writes it.
	 */
	public const RULE_SYSTEM_OWNED = 'systemOwned';

	/**
	 * Constructor.
	 *
	 * @param string                                                       $message    The refusal, as the API shows it.
	 * @param list<array{property: string, rule: string, message: string}> $violations Which property broke which rule.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-write-rule-names-its-property-and-rule
	 */
	public function __construct(
		string $message,
		private readonly array $violations,
	) {
		parent::__construct(message: $message);
	}//end __construct()

	/**
	 * Which property broke which rule.
	 *
	 * @return list<array{property: string, rule: string, message: string}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-refused-write-rule-names-its-property-and-rule
	 */
	public function getViolations(): array {
		return $this->violations;
	}//end getViolations()
}//end class
