<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * A PropertyRbacHandler mock that answers maySummarise() and mayReadOnSomeRow() the way the real handler does:
 * through the AggregateVisibility over itself, so the answers follow whatever the test stubbed on the mock
 * (isAdmin(), propertyAuthorizations(), ...).
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class PropertyRbacMocks {
	/**
	 * Make the two visibility questions of a handler mock follow its other stubs.
	 *
	 * @param PropertyRbacHandler&MockObject $rbac The mock.
	 *
	 * @return PropertyRbacHandler&MockObject The same mock.
	 */
	public static function answeringVisibility(PropertyRbacHandler&MockObject $rbac): PropertyRbacHandler&MockObject {
		$rbac->method('maySummarise')->willReturnCallback(
			static fn (?Schema $schema, string $property): bool => RbacRuleChecks::aggregateVisibility(rbac: $rbac)->maySummarise(schema: $schema, property: $property)
		);
		$rbac->method('mayReadOnSomeRow')->willReturnCallback(
			static fn (Schema $schema, string $property): bool => RbacRuleChecks::aggregateVisibility(rbac: $rbac)->mayReadOnSomeRow(schema: $schema, property: $property)
		);
		return $rbac;
	}//end answeringVisibility()
}//end class
