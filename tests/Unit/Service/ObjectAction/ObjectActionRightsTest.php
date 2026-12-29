<?php

/**
 * ObjectActionRights asks the access layer whether a user holds an action's right, also to assign themselves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRights;
use OCA\OpenRegister\Service\ObjectAction\RightCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The plain right is asked as the owner sees it; self-assignment only when the schema names it, and never through ownership.
 */
#[CoversClass(ObjectActionRights::class)]
#[UsesClass(RightCheck::class)]
#[UsesClass(PermissionAsk::class)]
final class ObjectActionRightsTest extends TestCase
{
    /**
     * The access layer.
     *
     * @var ObjectAccessInterface&MockObject
     */
    private ObjectAccessInterface&MockObject $access;

    /**
     * The asks the access layer received.
     *
     * @var list<PermissionAsk>
     */
    private array $asks = [];

    /**
     * An access layer that records every ask and answers the given verdict.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->access = $this->createMock(ObjectAccessInterface::class);
        $this->asks   = [];
    }//end setUp()

    /**
     * Let the access layer answer the given verdict and record the asks.
     *
     * @param bool $verdict The answer.
     *
     * @return void
     */
    private function answers(bool $verdict): void
    {
        $this->access->method('hasPermission')->willReturnCallback(
            function (PermissionAsk $ask) use ($verdict): bool {
                $this->asks[] = $ask;

                return $verdict;
            }
        );
    }//end answers()

    /**
     * A schema with the given authorization.
     *
     * @param array<string, mixed> $authorization The authorization block.
     *
     * @return Schema
     */
    private function schema(array $authorization): Schema
    {
        $schema = new Schema();
        $schema->setAuthorization($authorization);

        return $schema;
    }//end schema()

    /**
     * An object owned by alice in owner group "editors".
     *
     * @return ObjectEntity
     */
    private function ownedObject(): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setOwner('alice');
        $object->setAuthorization([ObjectAccessInterface::OWNER_GROUP_KEY => 'editors', 'read' => ['staff']]);

        return $object;
    }//end ownedObject()

    /**
     * The plain right is asked for the action, by the user, with the object's owner.
     *
     * @return void
     */
    public function testHoldsAsksForTheRightWithTheObjectsOwner(): void
    {
        $this->answers(verdict: true);
        $schema = $this->schema(authorization: []);
        $object = $this->ownedObject();

        $rights = new ObjectActionRights(permissions: $this->access);
        $this->assertTrue($rights->holds(check: new RightCheck(schema: $schema, right: 'approve', object: $object), userId: 'bob'));

        $this->assertCount(1, $this->asks);
        $this->assertSame($schema, $this->asks[0]->schema);
        $this->assertSame('approve', $this->asks[0]->action);
        $this->assertSame('bob', $this->asks[0]->userId);
        $this->assertSame('alice', $this->asks[0]->objectOwner);
        $this->assertSame($object, $this->asks[0]->object);
    }//end testHoldsAsksForTheRightWithTheObjectsOwner()

    /**
     * The access layer's refusal is the answer, and a schema-level check has no owner.
     *
     * @return void
     */
    public function testHoldsPassesARefusalOnAtSchemaLevel(): void
    {
        $this->answers(verdict: false);

        $rights = new ObjectActionRights(permissions: $this->access);
        $check  = new RightCheck(schema: $this->schema(authorization: []), right: 'update', object: null);
        $this->assertFalse($rights->holds(check: $check, userId: null));
        $this->assertNull($this->asks[0]->objectOwner);
        $this->assertNull($this->asks[0]->object);
    }//end testHoldsPassesARefusalOnAtSchemaLevel()

    /**
     * Self-assignment named in the authorization block is asked without the owner or the owner group.
     *
     * @return void
     */
    public function testSelfAssignNamedInTheBlockIsAskedWithoutOwnership(): void
    {
        $this->answers(verdict: true);
        $object = $this->ownedObject();
        $schema = $this->schema(authorization: ['claim' => ['staff']]);

        $rights = new ObjectActionRights(permissions: $this->access);
        $check  = new RightCheck(schema: $schema, right: 'update', object: $object);
        $this->assertTrue($rights->selfAssignHolds(check: $check, key: 'claim', userId: 'bob'));

        $ask = $this->asks[0];
        $this->assertSame('claim', $ask->action);
        $this->assertSame('bob', $ask->userId);
        $this->assertNull($ask->objectOwner);
        $this->assertNotSame($object, $ask->object);
        $this->assertNull($ask->object->getOwner());
        $this->assertSame(['read' => ['staff']], $ask->object->getAuthorization());
        $this->assertSame('alice', $object->getOwner(), 'The checked object itself keeps its owner.');
        $this->assertSame('editors', $object->getAuthorization()[ObjectAccessInterface::OWNER_GROUP_KEY]);
    }//end testSelfAssignNamedInTheBlockIsAskedWithoutOwnership()

    /**
     * A key the schema does not name is refused without asking the access layer.
     *
     * @return void
     */
    public function testSelfAssignNotNamedIsRefusedWithoutAsking(): void
    {
        $this->access->expects($this->never())->method('hasPermission');
        $this->access->expects($this->never())->method('matrixWithAppRows');

        $rights = new ObjectActionRights(permissions: $this->access);
        $check  = new RightCheck(schema: $this->schema(authorization: ['claim' => []]), right: 'update', object: null);
        $this->assertFalse($rights->selfAssignHolds(check: $check, key: 'claim', userId: 'bob'));
    }//end testSelfAssignNotNamedIsRefusedWithoutAsking()

    /**
     * A key a matrix row lists, after the app rows are added, is asked; a key no row lists is refused.
     *
     * @return void
     */
    public function testSelfAssignNamedByAMatrixRow(): void
    {
        $matrix = ['rows' => [['actions' => ['read']]]];
        $this->access->method('matrixWithAppRows')->willReturn(
            ['rows' => ['not a row', ['actions' => ['read']], ['actions' => [' claim ', 'update']]]]
        );
        $this->answers(verdict: true);
        $schema = $this->schema(authorization: [ObjectAccessInterface::MATRIX_KEY => $matrix]);
        $check  = new RightCheck(schema: $schema, right: 'update', object: null);

        $rights = new ObjectActionRights(permissions: $this->access);
        $this->assertTrue($rights->selfAssignHolds(check: $check, key: 'claim', userId: 'bob'));
        $this->assertNull($this->asks[0]->object);
        $this->assertFalse($rights->selfAssignHolds(check: $check, key: 'release', userId: 'bob'));
        $this->assertCount(1, $this->asks, 'A key no row lists is refused without asking.');
    }//end testSelfAssignNamedByAMatrixRow()

    /**
     * A matrix that is not a list, or rows that are not a list, name nothing.
     *
     * @return void
     */
    public function testSelfAssignWithoutUsableRowsIsRefused(): void
    {
        $this->access->expects($this->never())->method('hasPermission');
        $this->access->method('matrixWithAppRows')->willReturn(['rows' => 'none']);

        $rights = new ObjectActionRights(permissions: $this->access);
        $noMatrix = new RightCheck(schema: $this->schema(authorization: [ObjectAccessInterface::MATRIX_KEY => 'x']), right: 'update', object: null);
        $badRows  = new RightCheck(schema: $this->schema(authorization: [ObjectAccessInterface::MATRIX_KEY => []]), right: 'update', object: null);

        $this->assertFalse($rights->selfAssignHolds(check: $noMatrix, key: 'claim', userId: 'bob'));
        $this->assertFalse($rights->selfAssignHolds(check: $badRows, key: 'claim', userId: 'bob'));
    }//end testSelfAssignWithoutUsableRowsIsRefused()

    /**
     * A named key the access layer refuses is refused.
     *
     * @return void
     */
    public function testSelfAssignRefusedByTheAccessLayer(): void
    {
        $this->answers(verdict: false);

        $rights = new ObjectActionRights(permissions: $this->access);
        $check  = new RightCheck(schema: $this->schema(authorization: ['claim' => ['staff']]), right: 'update', object: $this->ownedObject());
        $this->assertFalse($rights->selfAssignHolds(check: $check, key: 'claim', userId: 'bob'));
    }//end testSelfAssignRefusedByTheAccessLayer()
}//end class
