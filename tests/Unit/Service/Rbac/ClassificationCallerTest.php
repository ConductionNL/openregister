<?php

/**
 * Unit test for ClassificationCaller.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ClassificationCaller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationCaller::class)]
class ClassificationCallerTest extends TestCase {

	public function testTheCallerKeepsItsUserGroupsAndAction(): void {
		$caller = new ClassificationCaller('alice', ['staff', 'legal'], 'read');

		$this->assertSame('alice', $caller->userId);
		$this->assertSame(['staff', 'legal'], $caller->groups);
		$this->assertSame('read', $caller->action);
		$this->assertNull($caller->administrator);
	}

	public function testAMemberOfTheAdminGroupIsAnAdministrator(): void {
		$this->assertTrue((new ClassificationCaller('root', ['staff', 'admin'], 'read'))->isAdministrator());
	}

	public function testACallerOutsideTheAdminGroupIsNotAnAdministrator(): void {
		$this->assertFalse((new ClassificationCaller('alice', ['staff'], 'read'))->isAdministrator());
		$this->assertFalse((new ClassificationCaller(null, [], 'read'))->isAdministrator());
	}

	public function testTheGroupMatchIsExact(): void {
		$this->assertFalse((new ClassificationCaller('bob', ['Admin', 'admins', ' admin'], 'update'))->isAdministrator());
	}

	public function testAnExplicitAnswerOverridesTheGroups(): void {
		$this->assertFalse((new ClassificationCaller('root', ['admin'], 'read', false))->isAdministrator());
		$this->assertTrue((new ClassificationCaller('alice', ['staff'], 'read', true))->isAdministrator());
	}
}//end class
