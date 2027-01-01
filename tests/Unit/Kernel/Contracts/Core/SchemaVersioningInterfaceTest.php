<?php

declare(strict_types=1);

/**
 * SchemaVersioningInterface names the classify and changelog roles as one type, so the
 * configuration import declares one named type phpmd can parse (openregister#23227).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaVersioningInterface;
use OCA\OpenRegister\Service\Schema\SchemaEvolution;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Checks which types satisfy the combined versioning contract.
 */
#[CoversNothing]
class SchemaVersioningInterfaceTest extends TestCase
{
    /**
     * The interface is exactly the two roles an import needs.
     *
     * @return void
     */
    public function testExtendsClassifierAndChangelogRoles(): void
    {
        $parents = class_implements(SchemaVersioningInterface::class);

        $this->assertArrayHasKey(SchemaChangeClassifierInterface::class, $parents);
        $this->assertArrayHasKey(SchemaChangelogInterface::class, $parents);
        $this->assertCount(2, $parents);
    }//end testExtendsClassifierAndChangelogRoles()

    /**
     * The versioning service and the evolution port both satisfy it, so the import
     * factory can hand either one to the handler.
     *
     * @return void
     */
    public function testServiceAndEvolutionPortSatisfyIt(): void
    {
        $this->assertTrue(is_subclass_of(SchemaVersioningService::class, SchemaVersioningInterface::class));
        $this->assertTrue(is_subclass_of(SchemaEvolution::class, SchemaVersioningInterface::class));
        $this->assertTrue(is_subclass_of(SchemaEvolutionInterface::class, SchemaVersioningInterface::class));
    }//end testServiceAndEvolutionPortSatisfyIt()
}//end class
