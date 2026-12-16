<?php

/**
 * Tests for AccessDeclarationValidators: each factory hands out a fresh validator of its kind, the annotation
 * names are the ones the validators read, and hierarchyParentOf() names the parent the hierarchy declares.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators;
use OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator;
use OCA\OpenRegister\Service\Rbac\HierarchyAnnotationValidator;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\HierarchyGrantExpander
 * @uses \OCA\OpenRegister\Service\Rbac\PermissionCatalogue
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
final class AccessDeclarationValidatorsTest extends TestCase {

	/**
	 * Each factory returns a new validator of the concrete kind.
	 *
	 * @return void
	 */
	public function testEachFactoryHandsOutAFreshValidator(): void {
		$this->assertInstanceOf(PermissionCatalogue::class, AccessDeclarationValidators::permissionCatalogue(null));
		$this->assertInstanceOf(AuthorizationDenyValidator::class, AccessDeclarationValidators::denyValidator());
		$this->assertInstanceOf(HierarchyAnnotationValidator::class, AccessDeclarationValidators::hierarchy());
		$this->assertNotSame(AccessDeclarationValidators::denyValidator(), AccessDeclarationValidators::denyValidator());
		$this->assertNotSame(AccessDeclarationValidators::hierarchy(), AccessDeclarationValidators::hierarchy());
	}

	/**
	 * The annotation names are the stored ones.
	 *
	 * @return void
	 */
	public function testTheAnnotationNamesAreTheStoredOnes(): void {
		$this->assertSame('x-openregister-hierarchy', AccessDeclarationValidators::HIERARCHY_ANNOTATION);
		$this->assertSame(Schema::HIERARCHY_ANNOTATION, AccessDeclarationValidators::HIERARCHY_ANNOTATION);
	}

	/**
	 * The parent a hierarchy declares is named, trimmed; no declaration names none.
	 *
	 * @return void
	 */
	public function testHierarchyParentOfNamesTheDeclaredParent(): void {
		$schema = new Schema();
		$this->assertNull(AccessDeclarationValidators::hierarchyParentOf($schema));

		$schema->setConfiguration(['x-openregister-hierarchy' => ['parent' => ' department ']]);
		$this->assertSame('department', AccessDeclarationValidators::hierarchyParentOf($schema));
	}
}//end class
