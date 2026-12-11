<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A RevealInterface for unit tests that masks with the real explicit-reveal rules and grants nothing,
 * so a test of a caller sees the masking a read applies without building ExplicitReveal's services.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;

/**
 * Masks through ExplicitRevealMasks; no reveal is ever granted.
 */
final class MaskingReveal implements RevealInterface {

	/**
	 * The object with every explicit-reveal value masked.
	 *
	 * @param Schema|null          $schema The schema.
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return array<string, mixed>
	 */
	public static function maskAll(?Schema $schema, array $object): array {
		return ExplicitRevealMasks::maskAll(schema: $schema, object: $object);
	}//end maskAll()

	/**
	 * The schema's explicit-reveal properties.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return array<int, string>
	 */
	public static function explicitProperties(?Schema $schema): array {
		return ExplicitRevealMasks::explicitProperties(schema: $schema);
	}//end explicitProperties()

	/**
	 * A change set with every explicit-reveal value masked.
	 *
	 * @param Schema|null          $schema  The schema.
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return array<string, mixed>
	 */
	public static function maskChanges(?Schema $schema, array $changed): array {
		return ExplicitRevealRules::maskChanges(schema: $schema, changed: $changed);
	}//end maskChanges()

	/**
	 * No reveal is granted.
	 *
	 * @param array<int, string> $objectIds The object ids.
	 * @param string             $property  The property.
	 *
	 * @return bool
	 */
	public function isGranted(array $objectIds, string $property): bool {
		return false;
	}//end isGranted()

	/**
	 * Runs the operation.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed
	 */
	public function trustedDuring(callable $operation): mixed {
		return $operation();
	}//end trustedDuring()
}//end class
