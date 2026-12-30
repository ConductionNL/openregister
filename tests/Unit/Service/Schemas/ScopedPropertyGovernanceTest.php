<?php

/**
 * Who may add a scoped property, and how many.
 *
 * 🔑 THE GATE IS THE SCOPE, NOT THE ADMIN FLAG. Gating on admin would mean
 * either every team waits on an administrator, which is the friction the
 * feature exists to remove, or administrators are handed out until the flag
 * means nothing. The group that OWNS the scope is the group that may add to it,
 * which is the same answer the read rule gives, so nobody can create a field
 * they would not then be allowed to see.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use DateTimeImmutable;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyCensus;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * `ScopedPropertyGovernance`.
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyCensus::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ScopedPropertyPromotion::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabularyException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
class ScopedPropertyGovernanceTest extends TestCase {
	use AdminFollowsGroups;


	/**
	 * Governance with the given caller and configuration.
	 *
	 * @param string|null   $userId  The caller.
	 * @param array<string> $groups  Their groups.
	 * @param int|null      $ceiling The configured ceiling, or null for the default.
	 *
	 * @return ScopedPropertyGovernance The service.
	 */
	private function governanceFor(
		?string $userId,
		array $groups = [],
		?int $ceiling = null,
	): ScopedPropertyGovernance {
		$session = $this->createMock(IUserSession::class);
		if ($userId === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$session->method('getUser')->willReturn($user);
		}

		$groupManager = $this->createMock(IGroupManager::class);

		$this->adminFollowsGroups(groupManager: $groupManager);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $app, string $key, int $default) use ($ceiling): int {
				if ($key === ScopedPropertyGovernance::CEILING_KEY && $ceiling !== null) {
					return $ceiling;
				}

				return $default;
			}
		);

		return new ScopedPropertyGovernance($session, $groupManager, $appConfig);
	}//end governanceFor()

	/**
	 * A schema holding the given properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWith(array $properties): Schema {
		$schema = new Schema();
		$schema->setId(11);
		$schema->setProperties($properties);

		return $schema;
	}//end schemaWith()

	/**
	 * A schema with the given number of properties at one scope.
	 *
	 * @param int    $count The number.
	 * @param string $scope The scope.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWithScopedProperties(int $count, string $scope): Schema {
		$properties = [];
		for ($i = 0; $i < $count; $i++) {
			$properties['field' . $i] = ['type' => 'string', 'scope' => $scope];
		}

		return $this->schemaWith($properties);
	}//end schemaWithScopedProperties()

	/**
	 * A member of the scope may add to it.
	 *
	 * @return void
	 */
	public function testAMemberOfTheScopeMayAdd(): void {
		$this->assertTrue($this->governanceFor('alice', ['team-a'])->mayAddAtScope('team-a'));
	}//end testAMemberOfTheScopeMayAdd()

	/**
	 * 🔴 A USER OUTSIDE THE SCOPE IS REFUSED, WHICH IS THE SPEC'S SCENARIO.
	 *
	 * @return void
	 */
	public function testAUserOutsideTheScopeIsRefused(): void {
		$this->assertFalse($this->governanceFor('bob', ['team-b'])->mayAddAtScope('team-a'));

		$this->expectException(ScopedPropertyException::class);
		$this->governanceFor('bob', ['team-b'])->assertMayAddAtScope(scope: 'team-a', path: 'salary');
	}//end testAUserOutsideTheScopeIsRefused()

	/**
	 * A member's assertion passes silently; an outsider's names the path and scope.
	 *
	 * @return void
	 */
	public function testTheAssertionAdmitsAMemberAndNamesTheRefusedPath(): void {
		$this->governanceFor('alice', ['team-a'])->assertMayAddAtScope(scope: 'team-a', path: 'salary');

		$this->expectException(ScopedPropertyException::class);
		$this->expectExceptionMessage("Adding 'salary' at scope 'team-a' is for members of that scope.");
		$this->governanceFor('bob', ['team-b'])->assertMayAddAtScope(scope: 'team-a', path: 'salary');
	}//end testTheAssertionAdmitsAMemberAndNamesTheRefusedPath()

	/**
	 * An anonymous caller is refused.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$this->assertFalse($this->governanceFor(null)->mayAddAtScope('team-a'));
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * 🔑 AN ADMIN IS ADMITTED, BUT THE FLAG IS NOT WHAT THE GATE ASKS FOR.
	 *
	 * The flag being sufficient is fine; the flag being REQUIRED is the thing
	 * refused, and the test above is what proves the gate is the scope: a
	 * non-admin member of the scope passes.
	 *
	 * @return void
	 */
	public function testAnAdminIsAdmittedWithoutBeingTheGate(): void {
		$this->assertTrue($this->governanceFor('root', ['admin'])->mayAddAtScope('team-a'));
		$this->assertTrue(
			$this->governanceFor('alice', ['team-a'])->mayAddAtScope('team-a'),
			'A non-admin member must pass, or the gate really is the admin flag.'
		);
	}//end testAnAdminIsAdmittedWithoutBeingTheGate()

	/**
	 * A scope at its ceiling refuses the next property, naming the ceiling.
	 *
	 * "Refused" alone sends the author to an administrator with nothing to say.
	 *
	 * @return void
	 */
	public function testAScopeAtItsCeilingRefusesAndNamesIt(): void {
		$governance = $this->governanceFor('alice', ['team-a'], 3);
		$schema     = $this->schemaWithScopedProperties(3, 'team-a');

		try {
			$governance->assertBelowCeiling(schema: $schema, field: new ScopedField(property: 'salary', scope: 'team-a'));
			$this->fail('A scope at its ceiling must refuse the next property.');
		} catch (ScopedPropertyException $e) {
			$this->assertStringContainsString('3', $e->getMessage());
			$this->assertStringContainsString('team-a', $e->getMessage());
		}
	}//end testAScopeAtItsCeilingRefusesAndNamesIt()

	/**
	 * A scope below its ceiling is allowed.
	 *
	 * The control: without it, a method that always throws would pass the test
	 * above.
	 *
	 * @return void
	 */
	public function testAScopeBelowItsCeilingIsAllowed(): void {
		$governance = $this->governanceFor('alice', ['team-a'], 3);

		$governance->assertBelowCeiling(schema: $this->schemaWithScopedProperties(2, 'team-a'), field: new ScopedField(property: 'salary', scope: 'team-a'));

		$this->expectNotToPerformAssertions();
	}//end testAScopeBelowItsCeilingIsAllowed()

	/**
	 * Another scope's properties do not count against this one.
	 *
	 * The ceiling is per scope. Counting every scoped property would let one
	 * busy team exhaust the allowance of every other.
	 *
	 * @return void
	 */
	public function testTheCeilingIsPerScope(): void {
		$governance = $this->governanceFor('alice', ['team-a'], 2);

		$this->assertSame(
			1,
			$governance->countAtScope(
				schema: $this->schemaWith([
					'a' => ['scope' => 'team-a'],
					'b' => ['scope' => 'team-b'],
					'c' => ['scope' => 'team-b'],
				]),
				field: new ScopedField(property: '', scope: 'team-a')
			)
		);
	}//end testTheCeilingIsPerScope()

	/**
	 * Editing an existing property does not count it twice.
	 *
	 * Without this, a scope at its ceiling could never edit any of the fields
	 * it already has.
	 *
	 * @return void
	 */
	public function testEditingAnExistingPropertyIsNotCountedTwice(): void {
		$governance = $this->governanceFor('alice', ['team-a'], 2);

		$governance->assertBelowCeiling(schema: $this->schemaWith([
				'a' => ['scope' => 'team-a'],
				'b' => ['scope' => 'team-a'],
			]), field: new ScopedField(property: 'b', scope: 'team-a'));

		$this->expectNotToPerformAssertions();
	}//end testEditingAnExistingPropertyIsNotCountedTwice()

	/**
	 * A ceiling of zero is treated as one rather than refusing everything.
	 *
	 * Zero would refuse every scoped property while reading like "no limit",
	 * which is the most confusing possible value.
	 *
	 * @return void
	 */
	public function testACeilingOfZeroIsNotTakenLiterally(): void {
		$this->assertSame(1, $this->governanceFor('alice', ['team-a'], 0)->ceiling());
	}//end testACeilingOfZeroIsNotTakenLiterally()

	/**
	 * A scoped property with no values is reported as unused.
	 *
	 * @return void
	 */
	public function testAPropertyWithNoValuesIsReportedUnused(): void {
		$report = $this->governanceFor('alice', ['team-a'])->unusedReport(
			schema: $this->schemaWith(['salary' => ['scope' => 'team-a'], 'name' => ['type' => 'string']]),
			census: new ScopedPropertyCensus(counts: ['salary' => 0], asOf: new DateTimeImmutable('2026-09-18'))
		);

		$this->assertCount(1, $report, 'Only scoped properties belong in this report.');
		$this->assertSame('salary', $report[0]['property']);
		$this->assertSame('unused', $report[0]['state']);
	}//end testAPropertyWithNoValuesIsReportedUnused()

	/**
	 * 🔴 A PROPERTY WITH NO COUNT IS UNKNOWN, NOT UNUSED.
	 *
	 * Absent evidence is not evidence of absence, and retiring a field on it
	 * would delete data somebody is relying on.
	 *
	 * @return void
	 */
	public function testAPropertyWithNoCountIsUnknownNotUnused(): void {
		$report = $this->governanceFor('alice', ['team-a'])->unusedReport(
			schema: $this->schemaWith(['salary' => ['scope' => 'team-a']]),
			census: new ScopedPropertyCensus(counts: [], asOf: new DateTimeImmutable('2026-09-18'))
		);

		$this->assertSame('unknown', $report[0]['state']);
		$this->assertNull($report[0]['values']);
	}//end testAPropertyWithNoCountIsUnknownNotUnused()

	/**
	 * A property with values is not reported as unused.
	 *
	 * @return void
	 */
	public function testAPropertyWithValuesIsInUse(): void {
		$report = $this->governanceFor('alice', ['team-a'])->unusedReport(
			schema: $this->schemaWith(['salary' => ['scope' => 'team-a']]),
			census: new ScopedPropertyCensus(counts: ['salary' => 40], asOf: new DateTimeImmutable('2026-09-18'))
		);

		$this->assertSame('in use', $report[0]['state']);
	}//end testAPropertyWithValuesIsInUse()
}//end class
