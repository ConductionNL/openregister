<?php

/**
 * ImportedEntityIdsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ImportedEntityIds;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;

/**
 * Collecting ids from an import result: entities, id-bearing objects and bare ids.
 */
class ImportedEntityIdsTest extends TestCase
{
    public function testAnythingThatIsNotAListGivesNoIds(): void
    {
        $ids = new ImportedEntityIds();

        $this->assertSame([], $ids->of(items: null));
        $this->assertSame([], $ids->of(items: 'abc'));
        $this->assertSame([], $ids->of(items: 5));
    }

    public function testEntitiesGiveTheirId(): void
    {
        $entity = new class extends Entity {
        };
        $entity->setId(7);

        $this->assertSame([7], (new ImportedEntityIds())->of(items: [$entity]));
    }

    public function testAnyObjectWithAGetIdMethodGivesItsId(): void
    {
        $object = new class {
            public function getId(): string
            {
                return 'uuid-1';
            }
        };

        $this->assertSame(['uuid-1'], (new ImportedEntityIds())->of(items: [$object]));
    }

    public function testBareIntegerAndStringIdsAreKept(): void
    {
        $this->assertSame([3, 'x'], (new ImportedEntityIds())->of(items: [3, 'x']));
    }

    public function testEverythingElseInTheListIsSkippedAndOrderIsKept(): void
    {
        $withoutId = new \stdClass();
        $object    = new class {
            public function getId(): int
            {
                return 9;
            }
        };

        $result = (new ImportedEntityIds())->of(items: [1, null, 2.5, true, ['a'], $withoutId, $object, 'b']);

        $this->assertSame([1, 9, 'b'], $result);
    }
}
