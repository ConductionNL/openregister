<?php

/**
 * RbacCollaborators hands out the collaborators the authorization code builds from one place.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\RbacCollaborators;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Each factory returns the collaborator it names, built from what it is given.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
#[CoversClass(RbacCollaborators::class)]
class RbacCollaboratorsTest extends TestCase
{
    /**
     * The object grant resolver is read from the container by its class name.
     *
     * @return void
     */
    public function testObjectGrantsAreResolvedFromTheContainer(): void
    {
        $resolver  = new \stdClass();
        $container = $this->createMock(originalClassName: ContainerInterface::class);
        $container->expects($this->once())->method('get')->with(ObjectGrantResolver::class)->willReturn($resolver);

        $this->assertSame(expected: $resolver, actual: RbacCollaborators::objectGrantsFrom(container: $container));
    }//end testObjectGrantsAreResolvedFromTheContainer()

    /**
     * The deny resolver is the plain DenyResolver, a new one each time.
     *
     * @return void
     */
    public function testTheDenyResolverIsTheDefaultOne(): void
    {
        $first = RbacCollaborators::denyResolver();

        $this->assertInstanceOf(expected: DenyResolver::class, actual: $first);
        $this->assertNotSame(expected: $first, actual: RbacCollaborators::denyResolver());
    }//end testTheDenyResolverIsTheDefaultOne()

    /**
     * Without an authorization block there is nothing to strip.
     *
     * @return void
     */
    public function testWithoutMcpScopeKeepsNullAndEmptyAsTheyAre(): void
    {
        $this->assertNull(actual: RbacCollaborators::withoutMcpScope(authorization: null));
        $this->assertSame(expected: [], actual: RbacCollaborators::withoutMcpScope(authorization: []));
    }//end testWithoutMcpScopeKeepsNullAndEmptyAsTheyAre()

    /**
     * Behaviour toggles that are not rule lists pass through untouched.
     *
     * @return void
     */
    public function testWithoutMcpScopeCarriesNonListEntriesThrough(): void
    {
        $this->assertSame(
            expected: ['public' => true, 'objectScope' => 'own'],
            actual: RbacCollaborators::withoutMcpScope(authorization: ['public' => true, 'objectScope' => 'own'])
        );
    }//end testWithoutMcpScopeCarriesNonListEntriesThrough()

    /**
     * The schema manage gate is built over the session, groups and schema mapper it is handed.
     *
     * @return void
     */
    public function testTheSchemaManageGateIsBuiltFromItsCollaborators(): void
    {
        $gate = RbacCollaborators::schemaManageGate(
            userSession: $this->createMock(originalClassName: IUserSession::class),
            groupManager: $this->createMock(originalClassName: IGroupManager::class),
            schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class)
        );

        $this->assertInstanceOf(expected: SchemaManageGate::class, actual: $gate);
    }//end testTheSchemaManageGateIsBuiltFromItsCollaborators()
}//end class
