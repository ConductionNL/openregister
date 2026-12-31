<?php
/**
 * The Kernel read contracts over Core's RBAC: a stored schema or register is handed on, anything else is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Object\PermissionEnforcementInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks;
use OCA\OpenRegister\Service\Rbac\PropertyReadRules;
use OCA\OpenRegister\Service\Rbac\ReadPurposeCheck;
use OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PropertyReadRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ReadPurposeCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class KernelReadAdaptersTest extends TestCase {

	public function testAStoredSchemaIsCheckedByTheHandlerAndItsRefusalPassesOn(): void {
		$schema = new Schema();
		$permissions = $this->createMock(PermissionEnforcementInterface::class);
		$permissions->expects($this->once())->method('checkPermission')->with($schema, 'read')
			->willThrowException(new RuntimeException('no read'));

		$this->expectExceptionMessage('no read');
		(new SchemaPermissionCheck($permissions))->checkPermission($schema, 'read');
	}

	public function testAnyOtherSchemaIsRefusedWithoutAskingTheHandler(): void {
		$permissions = $this->createMock(PermissionEnforcementInterface::class);
		$permissions->expects($this->never())->method('checkPermission');

		$this->expectException(NotAuthorizedException::class);
		(new SchemaPermissionCheck($permissions))->checkPermission($this->createMock(SchemaInterface::class), 'read');
	}

	public function testPropertyRulesAskTheHandlerForAStoredSchema(): void {
		$schema = new Schema();
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->method('couldReadProperty')->with($schema, 'bsn')->willReturn(true);
		$rbac->method('filterReadableProperties')->with($schema, ['a' => 1, 'b' => 2])->willReturn(['a' => 1]);
		$rules = new PropertyReadRules($rbac);

		$this->assertTrue($rules->couldReadProperty($schema, 'bsn'));
		$this->assertSame(['a' => 1], $rules->filterReadableProperties($schema, ['a' => 1, 'b' => 2]));
	}

	public function testPropertyRulesReadNothingOfAnyOtherSchema(): void {
		$rbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$rbac->expects($this->never())->method($this->anything());
		$rules = new PropertyReadRules($rbac);
		$other = $this->createMock(SchemaInterface::class);

		$this->assertFalse($rules->couldReadProperty($other, 'bsn'));
		$this->assertSame([], $rules->filterReadableProperties($other, ['a' => 1]));
	}

	public function testThePurposeGuardAnswersForStoredOnesAndNullPasses(): void {
		$register = new Register();
		$schema = new Schema();
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->method('enforce')->willReturnCallback(static fn (?Register $r, ?Schema $s): ?string => $r === $register && $s === null ? 'p1' : null);
		$guard->method('allows')->with($register, $schema)->willReturn(false);
		$check = new ReadPurposeCheck($guard);

		$this->assertSame('p1', $check->enforce($register, null));
		$this->assertFalse($check->allows($register, $schema));
	}

	public function testThePurposeCheckRefusesAnyOtherRegisterOrSchema(): void {
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->expects($this->never())->method($this->anything());
		$check = new ReadPurposeCheck($guard);

		$this->assertFalse($check->allows($this->createMock(RegisterInterface::class), null));
		$this->assertFalse($check->allows(null, $this->createMock(SchemaInterface::class)));
		$this->expectException(NotAuthorizedException::class);
		$check->enforce(null, $this->createMock(SchemaInterface::class));
	}

	public function testMaskedRefusesASchemaThatIsNotStored(): void {
		$this->assertSame(['a' => 1], (new ExplicitRevealMasks())->masked(null, ['a' => 1]));
		$this->expectException(InvalidArgumentException::class);
		(new ExplicitRevealMasks())->masked($this->createMock(SchemaInterface::class), ['a' => 1]);
	}
}
