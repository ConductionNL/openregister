<?php

/**
 * Unit tests for OwnershipVerdicts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipVerdicts;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * OwnershipVerdicts decides whether the caller may edit or assign a record.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
#[CoversClass(OwnershipVerdicts::class)]
#[UsesClass(NotAuthorizedException::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(OwnedRecord::class)]
#[UsesClass(OwnershipGuards::class)]
#[UsesClass(OwnershipLog::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
final class OwnershipVerdictsTest extends TestCase
{

    /**
     * The permission handler double.
     *
     * @var PermissionHandlerInterface&MockObject
     */
    private PermissionHandlerInterface&MockObject $permissions;

    /**
     * The user session double.
     *
     * @var IUserSession&MockObject
     */
    private IUserSession&MockObject $session;

    /**
     * The logger double.
     *
     * @var LoggerInterface&MockObject
     */
    private LoggerInterface&MockObject $logger;

    /**
     * Set up the doubles.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->permissions = $this->createMock(PermissionHandlerInterface::class);
        $this->session     = $this->createMock(IUserSession::class);
        $this->logger      = $this->createMock(LoggerInterface::class);
    }//end setUp()

    /**
     * The verdicts under test.
     *
     * @return OwnershipVerdicts
     */
    private function verdicts(): OwnershipVerdicts
    {
        return new OwnershipVerdicts(
            guards: new OwnershipGuards(
                userSession: $this->session,
                grantManage: $this->createMock(GrantManageGuard::class),
                permissions: $this->permissions
            ),
            log: new OwnershipLog(logger: $this->logger)
        );
    }//end verdicts()

    /**
     * A record of an object owned by `owner-1`.
     *
     * @return OwnedRecord
     */
    private static function record(): OwnedRecord
    {
        $object = new ObjectEntity();
        $object->setOwner('owner-1');

        return new OwnedRecord(register: new Register(), schema: new Schema(), object: $object);
    }//end record()

    /**
     * Edit follows the update permission, asked about the object and its owner.
     *
     * @return void
     */
    public function testMayEditFollowsTheUpdatePermission(): void
    {
        $record = self::record();
        $asked  = [];
        $this->permissions->method('hasPermission')->willReturnCallback(
            static function (PermissionAsk $ask) use (&$asked): bool {
                $asked[] = $ask->action;
                return count($asked) === 1;
            }
        );

        $this->assertTrue($this->verdicts()->mayEdit(schema: $record->schema, object: $record->object));
        $this->assertFalse($this->verdicts()->mayEdit(schema: $record->schema, object: $record->object));
        $this->assertSame(['update', 'update'], $asked);
    }//end testMayEditFollowsTheUpdatePermission()

    /**
     * A failing permission check refuses the edit and logs a warning.
     *
     * @return void
     */
    public function testMayEditRefusesWhenTheCheckFails(): void
    {
        $record = self::record();
        $this->permissions->method('hasPermission')->willThrowException(new RuntimeException('boom'));
        $this->logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('may edit; refusing'), $this->callback(static fn (array $context): bool => $context['error'] === 'boom'));

        $this->assertFalse($this->verdicts()->mayEdit(schema: $record->schema, object: $record->object));
    }//end testMayEditRefusesWhenTheCheckFails()

    /**
     * Assign is refused without a declared assign rule, and the permission is then not asked.
     *
     * @return void
     */
    public function testMayAssignNeedsADeclaredAssignRule(): void
    {
        $record = self::record();
        $this->permissions->method('resolveAuthorization')->willReturnOnConsecutiveCalls([], ['assign' => []], ['assign' => 'x']);
        $this->permissions->expects($this->never())->method('hasPermission');

        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
    }//end testMayAssignNeedsADeclaredAssignRule()

    /**
     * With assign declared, assign follows the assign permission.
     *
     * @return void
     */
    public function testMayAssignFollowsTheAssignPermission(): void
    {
        $record = self::record();
        $this->permissions->method('resolveAuthorization')->willReturn(['assign' => ['editors']]);
        $this->permissions->expects($this->exactly(2))
            ->method('hasPermission')
            ->with($this->callback(static fn (PermissionAsk $ask): bool => $ask->action === 'assign'))
            ->willReturnOnConsecutiveCalls(true, false);

        $this->assertTrue($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
    }//end testMayAssignFollowsTheAssignPermission()

    /**
     * An unreadable authorization block or a failing check refuses assign, each with a warning.
     *
     * @return void
     */
    public function testMayAssignRefusesOnErrors(): void
    {
        $record = self::record();
        $this->permissions->method('resolveAuthorization')->willReturnOnConsecutiveCalls(
            $this->throwException(new RuntimeException('unreadable')),
            ['assign' => ['editors']]
        );
        $this->permissions->method('hasPermission')->willThrowException(new RuntimeException('boom'));
        $this->logger->expects($this->exactly(2))->method('warning');

        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
        $this->assertFalse($this->verdicts()->mayAssign(schema: $record->schema, object: $record->object));
    }//end testMayAssignRefusesOnErrors()

    /**
     * Nobody signed in, or no assign rule, keeps assigning with administrators.
     *
     * @return void
     */
    public function testRequireAssignWithoutAUserOrRuleIsForAdministrators(): void
    {
        $this->session->method('getUser')->willReturn(null);

        $this->expectException(NotAuthorizedException::class);
        $this->expectExceptionMessage('Only an administrator may assign a record to somebody else');
        $this->verdicts()->requireAssignOnRecord(record: self::record());
    }//end testRequireAssignWithoutAUserOrRuleIsForAdministrators()

    /**
     * A signed-in user without the assign right is refused with the assign message; with it, nothing is thrown.
     *
     * @return void
     */
    public function testRequireAssignFollowsTheAssignRight(): void
    {
        $this->session->method('getUser')->willReturn($this->createMock(IUser::class));
        $this->permissions->method('resolveAuthorization')->willReturn(['assign' => ['editors']]);
        $this->permissions->method('hasPermission')->willReturnOnConsecutiveCalls(true, false);

        $this->verdicts()->requireAssignOnRecord(record: self::record());

        $this->expectException(NotAuthorizedException::class);
        $this->expectExceptionMessage('somebody holding assign on this record');
        $this->verdicts()->requireAssignOnRecord(record: self::record());
    }//end testRequireAssignFollowsTheAssignRight()
}//end class
