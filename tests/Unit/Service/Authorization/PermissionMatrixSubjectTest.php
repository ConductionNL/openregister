<?php

/**
 * Tests for the subject a permission matrix row is computed for.
 *
 * Pins the group and user constructors, the principal names a rule can reach a
 * subject under (own id, groups, the two pseudo groups, no duplicates) and the
 * administrator check for both subject types.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PermissionMatrixSubject.
 */
class PermissionMatrixSubjectTest extends TestCase {

	public function testGroupSubjectHasNoGroupsOfItsOwn(): void {
		$subject = PermissionMatrixSubject::group('editors');

		$this->assertSame('group', $subject->type);
		$this->assertSame('editors', $subject->id);
		$this->assertSame([], $subject->groups);
	}

	public function testUserSubjectReindexesItsGroups(): void {
		$subject = PermissionMatrixSubject::user('alice', [3 => 'editors', 7 => 'staff']);

		$this->assertSame('user', $subject->type);
		$this->assertSame('alice', $subject->id);
		$this->assertSame(['editors', 'staff'], $subject->groups);
	}

	public function testPrincipalsOfAGroupAreItsIdAndThePseudoGroups(): void {
		$this->assertSame(
			['editors', 'authenticated', 'public'],
			PermissionMatrixSubject::group('editors')->principals()
		);
	}

	public function testPrincipalsOfAUserAreIdGroupsAndPseudoGroupsWithoutDuplicates(): void {
		$subject = PermissionMatrixSubject::user('alice', ['editors', 'public', 'editors']);

		$this->assertSame(
			['alice', 'editors', 'public', 'authenticated'],
			$subject->principals()
		);
	}

	public function testOnlyTheAdminGroupItselfIsAnAdministratorGroup(): void {
		$this->assertTrue(PermissionMatrixSubject::group('admin')->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::group('administrators')->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::group('Admin')->isAdministrator());
	}

	public function testAUserIsAnAdministratorOnlyThroughMembershipOfTheAdminGroup(): void {
		$this->assertTrue(PermissionMatrixSubject::user('root', ['staff', 'admin'])->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::user('alice', ['staff'])->isAdministrator());
		$this->assertFalse(PermissionMatrixSubject::user('admin', ['staff'])->isAdministrator());
	}
}
