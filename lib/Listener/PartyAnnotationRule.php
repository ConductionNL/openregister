<?php
/**
 * The advisory x-openregister-party annotation rule of the schema save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use OCA\OpenRegister\Service\Party\PartyAnnotationValidator;

/**
 * Builds the `x-openregister-party` rule: advisory, validated by the party validator.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 */
final class PartyAnnotationRule {

	/**
	 * The rule.
	 *
	 * It is warned about rather than dropped: the failure a dropped declaration
	 * causes is a party schema that reads as an ordinary one, and the operator
	 * needs the field name to fix it.
	 *
	 * @return AdvisoryAnnotationRule
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function rule(): AdvisoryAnnotationRule {
		return new AdvisoryAnnotationRule(
			key: 'x-openregister-party',
			consequence: 'the schema is not treated as a party schema',
			errors: static fn (SchemaAnnotation $annotation): array => (new PartyAnnotationValidator())->validate($annotation->shape())
		);
	}//end rule()
}//end class
