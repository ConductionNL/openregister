<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * PermissionMatrixSubjects::of (groups for the group level, users with
 * their sorted groups for the user level, both ordered by id),
 * PermissionMatrixExport::header and ::chunks (CSV header comments with
 * booleans as JSON, JSON envelope with the rows inlined),
 * PartyRelationship::provenance and BreakGlassTake::moment.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Authorization\PermissionMatrixExport;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixProvenance;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixScope;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubject;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubjects;
use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use OCA\OpenRegister\Service\Rbac\PartyRelationship;
use OCA\OpenRegister\Service\Rbac\RelationshipTerms;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

class PermissionMatrixAndGrantCarriersDirectTest extends TestCase
{
    private function subjects(): PermissionMatrixSubjects
    {
        $groups = [];
        foreach (['redactie', 'admin', 'burgerzaken'] as $gid) {
            $group = $this->createMock(IGroup::class);
            $group->method('getGID')->willReturn($gid);
            $groups[] = $group;
        }

        $groupManager = $this->createMock(IGroupManager::class);
        $groupManager->method('search')->with('')->willReturn($groups);
        $groupManager->method('getUserGroupIds')->willReturnCallback(
            static fn (IUser $user): array => ['zoe' => ['redactie', 'admin'], 'anna' => []][$user->getUID()]
        );

        $userManager = $this->createMock(IUserManager::class);
        $userManager->method('callForAllUsers')->willReturnCallback(
            function (callable $each): void {
                foreach (['zoe', 'anna'] as $uid) {
                    $user = $this->createMock(IUser::class);
                    $user->method('getUID')->willReturn($uid);
                    $each($user);
                }
            }
        );

        return new PermissionMatrixSubjects($groupManager, $userManager);
    }

    public function testSubjectsOfTheGroupLevelAreGroupsById(): void
    {
        $subjects = $this->subjects()->of(PermissionMatrixSubject::TYPE_GROUP);

        $this->assertSame(['admin', 'burgerzaken', 'redactie'], array_map(static fn ($s) => $s->id, $subjects));
        $this->assertSame([PermissionMatrixSubject::TYPE_GROUP], array_unique(array_map(static fn ($s) => $s->type, $subjects)));
    }

    public function testSubjectsOfTheUserLevelAreUsersWithSortedGroups(): void
    {
        $subjects = $this->subjects()->of(PermissionMatrixSubject::TYPE_USER);

        $this->assertSame(['anna', 'zoe'], array_map(static fn ($s) => $s->id, $subjects));
        $this->assertSame([], $subjects[0]->groups);
        $this->assertSame(['admin', 'redactie'], $subjects[1]->groups);
        $this->assertSame(PermissionMatrixSubject::TYPE_USER, $subjects[1]->type);
    }

    public function testTheUserLevelDoesNotListTheGroups(): void
    {
        $groupManager = $this->createMock(IGroupManager::class);
        $groupManager->expects($this->never())->method('search');
        $groupManager->method('getUserGroupIds')->willReturn([]);
        $userManager = $this->createMock(IUserManager::class);
        $userManager->method('callForAllUsers')->willReturnCallback(
            function (callable $each): void {
                $user = $this->createMock(IUser::class);
                $user->method('getUID')->willReturn('zoe');
                $each($user);
            }
        );

        $subjects = (new PermissionMatrixSubjects($groupManager, $userManager))->of(PermissionMatrixSubject::TYPE_USER);

        $this->assertSame(['zoe'], array_map(static fn ($s) => $s->id, $subjects));
    }

    private function export(): PermissionMatrixExport
    {
        $provenance = new PermissionMatrixProvenance('2026-12-06T14:00:00+00:00', 'admin', 'oc123', new PermissionMatrixScope('group', 'enforced'));
        $seal       = ['rowCount' => 2, 'sha256' => 'abc', 'objectGrantsListed' => false];
        $rows       = static function (): \Generator {
            yield ['subjectType' => 'group', 'subject' => 'admin'];
            yield ['subjectType' => 'group', 'subject' => 'redactie'];
        };

        return new PermissionMatrixExport($provenance, $seal, \Closure::fromCallable($rows));
    }

    public function testExportHeaderCarriesProvenanceAndSeal(): void
    {
        $export = $this->export();

        $this->assertSame(
            [
                'generatedAt'        => '2026-12-06T14:00:00+00:00',
                'generatedBy'        => 'admin',
                'instanceId'         => 'oc123',
                'level'              => 'group',
                'denyEnforcement'    => 'enforced',
                'objectGrantsListed' => false,
                'rowCount'           => 2,
                'sha256'             => 'abc',
            ],
            $export->header()
        );
        $this->assertSame(2, $export->rowCount());
        $this->assertSame('abc', $export->sha256());
    }

    public function testExportCsvStartsWithCommentedHeader(): void
    {
        $chunks = iterator_to_array($this->export()->chunks(PermissionMatrixExport::FORMAT_CSV), false);

        $this->assertCount(3, $chunks);
        $this->assertStringContainsString("# objectGrantsListed: false\n", $chunks[0]);
        $this->assertStringContainsString("# rowCount: 2\n", $chunks[0]);
        $this->assertStringEndsWith(implode(',', PermissionMatrixExporter::COLUMNS)."\n", $chunks[0]);
        $this->assertSame(PermissionMatrixExporter::csvLine(['subjectType' => 'group', 'subject' => 'redactie']), $chunks[2]);
    }

    public function testExportJsonIsOneDocumentWithTheRows(): void
    {
        $json = implode('', iterator_to_array($this->export()->chunks(PermissionMatrixExport::FORMAT_JSON), false));
        $doc  = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('abc', $doc['sha256']);
        $this->assertFalse($doc['objectGrantsListed']);
        $this->assertSame(
            [['subjectType' => 'group', 'subject' => 'admin'], ['subjectType' => 'group', 'subject' => 'redactie']],
            $doc['rows']
        );
    }

    public function testPartyRelationshipProvenance(): void
    {
        $relationship = new PartyRelationship('rel-1', 'person-1', 'org-2', new RelationshipTerms('gemachtigde', '2026-01-01', null));

        $this->assertSame(
            [
                'uuid'       => 'rel-1',
                'schema'     => '42',
                'type'       => 'gemachtigde',
                'from'       => 'person-1',
                'to'         => 'org-2',
                'validFrom'  => '2026-01-01',
                'validUntil' => null,
            ],
            $relationship->provenance('42')
        );
    }

    public function testBreakGlassMomentIsUtcAtom(): void
    {
        $this->assertSame('1970-01-01T00:00:00+00:00', BreakGlassTake::moment(0));
        $this->assertSame('2026-12-06T14:30:00+00:00', BreakGlassTake::moment(1796567400));
    }
}
