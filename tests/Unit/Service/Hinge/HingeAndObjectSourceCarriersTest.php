<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Hinge and Service/ObjectSource carriers no
 * test named: each keeps what it is given; a referenced-by page filters on
 * the target's relations with its RBAC choice; a tables target loads its
 * columns once; and the installed-app check answers the app manager's
 * verdict for the provider's required app, false when asking fails.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hinge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Hinge\InheritedReference;
use OCA\OpenRegister\Service\Hinge\LensTarget;
use OCA\OpenRegister\Service\Hinge\ReferencedByPage;
use OCA\OpenRegister\Service\Hinge\ReferencingTable;
use OCA\OpenRegister\Service\ObjectSource\InstalledAppCheck;
use OCA\OpenRegister\Service\ObjectSource\TablesObjectTarget;
use OCA\OpenRegister\Service\ObjectSource\TablesReadScope;
use OCA\OpenRegister\Service\ObjectSource\ViewFacet;
use OCA\OpenRegister\Service\ObjectSource\ViewRowsRequest;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class HingeAndObjectSourceCarriersTest extends TestCase
{
    public function testHingeCarriersKeepTheirParts(): void
    {
        $inherited = new InheritedReference(['schema' => 'zaak'], 'uuid-1');
        self::assertSame(['schema' => 'zaak'], $inherited->source);
        self::assertSame('uuid-1', $inherited->value);

        $lens = new LensTarget('#/zaak', ['type' => 'string']);
        self::assertSame('#/zaak', $lens->reference);
        self::assertSame(['type' => 'string'], $lens->property);

        $register = new Register();
        $schema   = new Schema();
        $table    = new ReferencingTable(['name' => 't_1'], $register, $schema);
        self::assertSame([['name' => 't_1'], $register, $schema], [$table->tableInfo, $table->register, $table->schema]);
    }

    public function testAReferencedByPageFiltersOnTheTargetsRelations(): void
    {
        $page = new ReferencedByPage('target-1', 20, 40, false);
        self::assertSame(['target-1', 20, 40, false], [$page->targetUuid, $page->limit, $page->offset, $page->rbac]);
        self::assertSame(['_relations_contains' => 'target-1', '_rbac' => false], $page->filters());
        self::assertTrue((new ReferencedByPage('target-1', 20, 0, true))->filters()['_rbac']);
    }

    public function testObjectSourceCarriersKeepTheirParts(): void
    {
        $facet = new ViewFacet('status', ['open' => 3]);
        self::assertSame(['status', ['open' => 3]], [$facet->field, $facet->values]);

        $schema  = new Schema();
        $request = new ViewRowsRequest($schema, ['_limit' => 5], ['viewId' => 2]);
        self::assertSame([$schema, ['_limit' => 5], ['viewId' => 2]], [$request->schema, $request->query, $request->config]);
    }

    public function testATablesTargetLoadsItsColumnsOnce(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $scope    = new TablesReadScope(7, 'jan');
        $target   = new TablesObjectTarget($register, $schema, $scope);
        self::assertSame([$register, $schema, $scope], [$target->register, $target->schema, $target->scope]);

        $loads = 0;
        $load  = function () use (&$loads): array {
            $loads++;
            return [['id' => 1, 'title' => 'Naam']];
        };
        self::assertSame([['id' => 1, 'title' => 'Naam']], $target->columns($load));
        self::assertSame([['id' => 1, 'title' => 'Naam']], $target->columns($load));
        self::assertSame(1, $loads);
    }

    public function testTheInstalledAppCheckAsksForTheRequiredApp(): void
    {
        $manager = $this->createMock(IAppManager::class);
        $manager->expects(self::exactly(2))->method('isInstalled')->with('tables')
            ->willReturnOnConsecutiveCalls(true, false);
        $provider = self::provider($manager);
        self::assertTrue($provider->isEnabled());
        self::assertFalse($provider->isEnabled());
    }

    public function testTheInstalledAppCheckIsFalseWhenAskingFails(): void
    {
        $manager = $this->createStub(IAppManager::class);
        $manager->method('isInstalled')->willThrowException(new RuntimeException('no app manager'));
        self::assertFalse(self::provider($manager)->isEnabled());
    }

    private static function provider(IAppManager $appManager): object
    {
        return new class ($appManager) {
            use InstalledAppCheck;

            public const REQUIRED_APP = 'tables';

            public function __construct(private IAppManager $appManager)
            {
            }
        };
    }
}
