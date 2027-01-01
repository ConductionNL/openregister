<?php

/**
 * RBAC Core Logic Unit Tests
 *
 * Tests the fundamental RBAC permission logic in the Schema class.
 * These tests focus on the core permission checking mechanisms and validation.
 *
 * ## Test Coverage (14 tests):
 *
 * ### Core Permission Logic Tests:
 * - testSchemaHasPermissionOpenAccess: Tests that schemas with no authorization allow all operations
 * - testSchemaHasPermissionAdminOverride: Tests that admin users bypass all restrictions
 * - testSchemaHasPermissionOwnerOverride: Tests that object owners have full access to their objects
 * - testSchemaHasPermissionGroupAuthorizationPositive: Tests authorized group access
 * - testSchemaHasPermissionGroupAuthorizationNegative: Tests unauthorized group blocking
 * - testSchemaHasPermissionMissingAction: Tests that unspecified actions default to open access
 * - testSchemaHasPermissionPublicAccess: Tests public group access patterns
 * - testSchemaHasPermissionEdgeCases: Tests empty inputs and boundary conditions
 *
 * ### Utility Method Tests:
 * - testSchemaGetAuthorizedGroups: Tests retrieval of groups authorized for specific actions
 *
 * ### Real-World Scenario Tests:
 * - testStaffOnlySchemaScenario: Tests complete staff-only access pattern
 * - testPublicReadSchemaScenario: Tests public read with restricted write pattern
 * - testComplexPermissionScenarios: Tests complex multi-condition scenarios
 *
 * ### Validation Tests:
 * - testSchemaAuthorizationValidation: Tests validation of authorization structure
 * - testSchemaAuthorizationValidationEdgeCases: Tests validation error handling
 *
 * ## Related Test Files:
 * - RbacComprehensiveTest.php: Data-driven tests covering all 64 RBAC scenarios systematically
 * - ObjectServiceRbacTest.php: Tests RBAC integration with ObjectService and Nextcloud APIs
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantActor;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantObject;
use OCA\OpenRegister\Kernel\Contracts\Value\GrantQuery;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaGrantEvaluator;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for RBAC functionality
 */
class RbacTest extends TestCase {
	/** @var MockObject|IUserSession */
	private $userSession;

	/** @var MockObject|IGroupManager */
	private $groupManager;

	/** @var MockObject|IUserManager */
	private $userManager;

	/** @var MockObject|IUser */
	private $mockUser;

	/**
	 * Set up test fixtures
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mockUser = $this->createMock(IUser::class);
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Open Access (No Authorization)
	 * Should allow all users to perform all actions
	 */
	public function testSchemaHasPermissionOpenAccess(): void {
		// Create schema with no authorization (open access).
		$schema = new Schema();
		$schema->setAuthorization([]);

		// Test all CRUD operations for different user types.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'delete')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'read')));

		// Test with null authorization (also open access).
		$schema->setAuthorization(null);
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('anyone', 'update')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Admin Override
	 * Admin group should always have full access regardless of authorization
	 */
	public function testSchemaHasPermissionAdminOverride(): void {
		// Create restrictive schema (staff only).
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['staff'],
			'read' => ['staff'],
			'update' => ['staff'],
			'delete' => ['staff']
		]);

		// Admin group should bypass all restrictions.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('admin', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('admin', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('admin', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('admin', 'delete')));

		// Admin userGroup parameter should also work.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('other', 'create', 'user123', 'admin')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Owner Privilege Override
	 * Object owners should have full access to their specific objects
	 */
	public function testSchemaHasPermissionOwnerOverride(): void {
		// Create restrictive schema.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['staff'],
			'read' => ['staff'],
			'update' => ['staff'],
			'delete' => ['managers']
		]);

		// User not in authorized groups should be blocked normally.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read', 'user123')));

		// Same user should have access when they own the object.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read', 'user123', null, 'user123')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'update', 'user123', null, 'user123')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'delete', 'user123', null, 'user123')));

		// Different owner should not grant access.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read', 'user123', null, 'user456')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Group-Based Authorization (Positive Cases)
	 */
	public function testSchemaHasPermissionGroupAuthorizationPositive(): void {
		// Create collaborative schema with specific permissions.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors', 'managers'],
			'read' => ['viewers', 'editors', 'managers'],
			'update' => ['editors', 'managers'],
			'delete' => ['managers']
		]);

		// Test authorized groups can perform allowed actions.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'delete')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Group-Based Authorization (Negative Cases)
	 */
	public function testSchemaHasPermissionGroupAuthorizationNegative(): void {
		// Create collaborative schema with specific permissions.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors', 'managers'],
			'read' => ['viewers', 'editors', 'managers'],
			'update' => ['editors', 'managers'],
			'delete' => ['managers']
		]);

		// Test unauthorized groups are blocked from restricted actions.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'update')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'delete')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'delete')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'create')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Missing Action (Fail-Closed for Unspecified Actions)
	 */
	public function testSchemaHasPermissionMissingAction(): void {
		// Create schema with partial authorization.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors'],
			'delete' => ['managers']
			// read and update not specified.
		]);

		// rbac-default-deny: unspecified actions on a non-empty authorization
		// block are now denied (fail-closed), including for `public`.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('anyone', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'update')));

		// Specified actions should respect restrictions.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'delete')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'delete')));
	}

	/**
	 * Test SchemaGrantEvaluator::allows() - Public Access
	 */
	public function testSchemaHasPermissionPublicAccess(): void {
		// Create schema with public read access.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors'],
			'read' => ['public'],
			'update' => ['editors'],
			'delete' => ['managers']
		]);

		// Public should have read access.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'read')));

		// Public should not have other permissions.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'update')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'delete')));
	}

	/**
	 * Test Schema::getAuthorizedGroups()
	 */
	public function testSchemaGetAuthorizedGroups(): void {
		// Test open access schema.
		$schema = new Schema();
		$schema->setAuthorization([]);
		$this->assertEmpty($schema->getAuthorizedGroups('read'));

		// Test schema with specific permissions.
		$schema->setAuthorization([
			'create' => ['editors', 'managers'],
			'read' => ['viewers', 'editors', 'managers'],
			'update' => ['editors'],
			'delete' => ['managers']
		]);

		$this->assertEquals(['editors', 'managers'], $schema->getAuthorizedGroups('create'));
		$this->assertEquals(['viewers', 'editors', 'managers'], $schema->getAuthorizedGroups('read'));
		$this->assertEquals(['editors'], $schema->getAuthorizedGroups('update'));
		$this->assertEquals(['managers'], $schema->getAuthorizedGroups('delete'));
		$this->assertEmpty($schema->getAuthorizedGroups('nonexistent'));
	}

	/**
	 * Test real-world scenario: Staff Only Schema
	 */
	public function testStaffOnlySchemaScenario(): void {
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['staff'],
			'read' => ['staff'],
			'update' => ['staff'],
			'delete' => ['managers', 'staff']
		]);

		// Staff should have full access except delete needs managers too.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'delete')));

		// Managers should only have delete access.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'delete')));

		// Other groups should have no access.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'read')));
	}

	/**
	 * Test real-world scenario: Public Read Schema
	 */
	public function testPublicReadSchemaScenario(): void {
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors', 'managers'],
			'read' => ['public', 'editors', 'managers'], // Allow editors and managers to read too
			'update' => ['editors', 'managers'],
			'delete' => ['managers']
		]);

		// Public should only have read access.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'update')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('public', 'delete')));

		// Editors should have create, read, update.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'update')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'delete')));

		// Managers should have full access.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'create')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'read')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'update')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('managers', 'delete')));

		// Viewers should have no access (not included in any groups).
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'create')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'update')));
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'delete')));
	}

	/**
	 * Test edge cases and error conditions
	 */
	public function testSchemaHasPermissionEdgeCases(): void {
		$schema = new Schema();
		$schema->setAuthorization([
			'read' => ['editors']
		]);

		// Empty group ID should be denied.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('', 'read')));

		// rbac-default-deny: an unspecified action on a non-empty authorization
		// block is denied (was: allowed under the old permissive default).
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', '')));

		// User in authorized group should still have access regardless of object owner.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'read', 'user1', null, 'user2')));

		// User NOT in authorized group should be denied access when different from object owner.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read', 'user1', null, 'user2')));
	}

	/**
	 * Test complex permission scenarios with multiple conditions
	 */
	public function testComplexPermissionScenarios(): void {
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['contributors', 'editors'],
			'read' => ['viewers', 'contributors', 'editors'],
			'update' => ['editors'],
			'delete' => ['editors']
		]);

		// Test combinations of conditions.

		// Regular user in authorized group.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('editors', 'create', 'user1')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('viewers', 'read', 'user2')));

		// User not in authorized group but is object owner.
		$this->assertFalse((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'read', 'user3')));
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'read', 'user3', null, 'user3')));

		// Admin user overrides everything.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('any-group', 'delete', 'admin-user', 'admin')));

		// Multiple scenarios combined.
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('contributors', 'create', 'user4', null, 'user5'))); // authorized group
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('staff', 'delete', 'user4', null, 'user4'))); // object owner
		$this->assertTrue((new SchemaGrantEvaluator())->allows(authorization: $schema->getAuthorization(), query: $this->grantQuery('random', 'update', 'admin', 'admin'))); // admin override
	}

	/**
	 * Test Schema validation of authorization structure
	 */
	public function testSchemaAuthorizationValidation(): void {
		// Test valid authorization structure.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => ['editors'],
			'read' => ['public', 'viewers'],
			'update' => ['editors', 'managers'],
			'delete' => ['managers']
		]);

		$this->assertTrue(CheckedSchema::authorizationIsValid($schema));

		// Test invalid action should throw exception.
		$schema2 = new Schema();
		$schema2->setAuthorization([
			'invalid-action' => ['editors'] // invalid CRUD action
		]);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid authorization action 'invalid-action'");
		CheckedSchema::authorizationIsValid($schema2);
	}

	/**
	 * Test more authorization validation edge cases
	 */
	public function testSchemaAuthorizationValidationEdgeCases(): void {
		// Test non-array groups should throw exception.
		$schema = new Schema();
		$schema->setAuthorization([
			'create' => 'not-an-array' // should be array
		]);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Authorization rules for action 'create'");
		CheckedSchema::authorizationIsValid($schema);
	}

	/**
	 * The GrantQuery SchemaGrantEvaluator::allows() takes, built from the group, action, actor and object fields.
	 *
	 * @return GrantQuery
	 */
	private function grantQuery(
		string $groupId,
		string $action,
		?string $userId = null,
		?string $userGroup = null,
		?string $objectOwner = null,
		?array $objectData = null,
		?string $objectOrganisation = null,
		?string $activeOrganisation = null,
	): GrantQuery {
		return new GrantQuery(
			groupId: $groupId,
			action: $action,
			actor: new GrantActor(userId: $userId, userGroup: $userGroup, activeOrganisation: $activeOrganisation),
			object: new GrantObject(owner: $objectOwner, data: $objectData, organisation: $objectOrganisation)
		);
	}
}
