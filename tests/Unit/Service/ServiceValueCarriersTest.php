<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service value carriers no test named (Aggregation,
 * Audit, Calendar, Delegation, Deletion, Exchange, File, Geo, Merge,
 * Notification, Party, Rbac, Search, User, and four at the Service root).
 * Each keeps every constructor argument under its own name, and every one
 * of those fields is read-only, so a carrier handed to a collaborator
 * cannot be changed under its caller. An address query defaults to five
 * results from every source.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeImmutable;
use Error;
use OCA\OpenRegister\Kernel\Contracts\TaskLocation;
use OCA\OpenRegister\Service\Aggregation\NativeOperatorTerm;
use OCA\OpenRegister\Service\Audit\ReportRemoval;
use OCA\OpenRegister\Service\Audit\SettingChange;
use OCA\OpenRegister\Service\Calendar\EventSpan;
use OCA\OpenRegister\Service\CollectivePageDraft;
use OCA\OpenRegister\Service\Delegation\ConsentRequest;
use OCA\OpenRegister\Service\Deletion\ScopeMember;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use OCA\OpenRegister\Service\File\FileContentChange;
use OCA\OpenRegister\Service\Geo\AddressQuery;
use OCA\OpenRegister\Service\Merge\MergeDecision;
use OCA\OpenRegister\Service\Notification\ClearedMailing;
use OCA\OpenRegister\Service\Notification\ReferenceProperty;
use OCA\OpenRegister\Service\Party\PartyAddressLookup;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Rbac\MemberOfLookup;
use OCA\OpenRegister\Service\Rbac\PersonMatch;
use OCA\OpenRegister\Service\RetentionPass;
use OCA\OpenRegister\Service\Search\SearchFieldTermsResult;
use OCA\OpenRegister\Service\SharedSchemaUse;
use OCA\OpenRegister\Service\StoredTask;
use OCA\OpenRegister\Service\User\AccountPropertyChange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class ServiceValueCarriersTest extends TestCase
{
    /**
     * @return array<string, array{class-string, array<string, mixed>}>
     */
    public static function carriers(): array
    {
        return [
            'NativeOperatorTerm'    => [NativeOperatorTerm::class, ['operator' => 'gte', 'operand' => 5]],
            'PersonMatch'           => [PersonMatch::class, ['field' => 'assignee', 'userId' => 'anouk']],
            'ScopeMember'           => [ScopeMember::class, ['name' => 'documents', 'expected' => 3]],
            'MemberOfLookup'        => [MemberOfLookup::class, ['spec' => ['group' => 'staff'], 'userId' => 'anouk']],
            'SettingChange'         => [SettingChange::class, ['path' => 'retention.days', 'old' => 30, 'new' => null]],
            'FileContentChange'     => [FileContentChange::class, ['content' => 'abc', 'tags' => ['besluit']]],
            'AddressQuery'          => [AddressQuery::class, ['query' => 'Stadhuisplein 1', 'maxItems' => 10, 'bagOnly' => true]],
            'ReferenceProperty'     => [ReferenceProperty::class, ['name' => 'zaak', 'ref' => '#/components/schemas/zaak']],
            'CollectivePageDraft'   => [CollectivePageDraft::class, ['collectiveId' => 4, 'title' => 'Werkinstructie']],
            'RetentionPass'         => [RetentionPass::class, ['now' => new DateTime('2026-12-06'), 'dryRun' => true]],
            'SharedSchemaUse'       => [SharedSchemaUse::class, ['schemaId' => 9, 'registerIds' => [2, 3]]],
            'ClearedMailing'        => [
                ClearedMailing::class,
                ['subject' => 'Besluit', 'body' => 'Tekst', 'decisions' => ['to' => 'ok']],
            ],
            'PartyAddressLookup'    => [PartyAddressLookup::class, ['needle' => '1234AB', 'definition' => new PartyDefinition()]],
            'StoredTask'            => [
                StoredTask::class,
                ['at' => new TaskLocation(calendarId: 3, uri: 't.ics'), 'calendarData' => 'BEGIN:VCALENDAR'],
            ],
            'ReportRemoval'         => [ReportRemoval::class, ['at' => new DateTime('2026-12-06'), 'auditUuid' => null]],
            'JobKeyRequest'         => [JobKeyRequest::class, ['jobName' => 'export', 'uid' => 'anouk', 'organisation' => 'org-1']],
            'SearchFieldTermsResult' => [SearchFieldTermsResult::class, ['filters' => ['status' => 'open'], 'remaining' => 'rest']],
            'ConsentRequest'        => [
                ConsentRequest::class,
                ['principal' => 'anouk', 'actingAs' => 'jan', 'scope' => ['read'], 'reason' => 'vervanging'],
            ],
            'MergeDecision'         => [
                MergeDecision::class,
                ['decisions' => ['name' => 'left'], 'decidedBy' => 'anouk', 'reason' => 'dubbel'],
            ],
            'AccountPropertyChange' => [AccountPropertyChange::class, ['property' => 'email', 'value' => 'anouk@example.org']],
            'EventSpan'             => [
                EventSpan::class,
                ['start' => new DateTimeImmutable('2026-12-06'), 'end' => new DateTimeImmutable('2026-12-07'), 'allDay' => true],
            ],
        ];
    }

    /**
     * @param class-string         $class The carrier.
     * @param array<string, mixed> $args  Its constructor arguments by name.
     *
     * @return void
     */
    #[DataProvider('carriers')]
    public function testACarrierKeepsEveryArgumentUnderItsOwnName(string $class, array $args): void
    {
        $carrier = new $class(...$args);

        foreach ($args as $name => $value) {
            $this->assertSame($value, $carrier->$name, $class . '::$' . $name);
        }
    }

    /**
     * @param class-string         $class The carrier.
     * @param array<string, mixed> $args  Its constructor arguments by name.
     *
     * @return void
     */
    #[DataProvider('carriers')]
    public function testEveryFieldOfACarrierIsReadOnly(string $class, array $args): void
    {
        $reflection = new ReflectionClass($class);
        $parameters = $reflection->getConstructor()?->getParameters() ?? [];

        $this->assertNotSame([], $parameters);
        foreach ($parameters as $parameter) {
            $this->assertTrue($parameter->isPromoted(), $class . '::$' . $parameter->getName() . ' is promoted');
            $this->assertTrue(
                $reflection->getProperty($parameter->getName())->isReadOnly(),
                $class . '::$' . $parameter->getName() . ' is read-only'
            );
        }

        $carrier = new $class(...$args);
        $first   = array_key_first($args);
        $this->expectException(Error::class);
        $carrier->$first = $args[$first];
    }

    public function testAnAddressQueryDefaultsToFiveResultsFromEverySource(): void
    {
        $query = new AddressQuery(query: 'Stadhuisplein 1');

        $this->assertSame('Stadhuisplein 1', $query->query);
        $this->assertSame(5, $query->maxItems);
        $this->assertFalse($query->bagOnly);
    }
}
