<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of twenty-four scalar carriers that tests only reached
 * through their callers (cache/or-indirect-only-remaining-2026-12-06T1040):
 * each hands back exactly what it was given, under the property name its
 * callers read, the optional ClientSearch::search defaults to nothing, and no
 * property accepts a write after construction.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Mcp\Command\ReindexScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry;
use OCA\OpenRegister\Search\Service\Reporting\SheetHeading;
use OCA\OpenRegister\Service\Archival\DateSource;
use OCA\OpenRegister\Service\Archival\IndexedRule;
use OCA\OpenRegister\Service\Archival\MdtoMappingEntry;
use OCA\OpenRegister\Service\Dbal\TableRef;
use OCA\OpenRegister\Service\Dmn\ResolvedInputs;
use OCA\OpenRegister\Service\Edepot\PremisIdentifier;
use OCA\OpenRegister\Service\Form\FixedValue;
use OCA\OpenRegister\Service\Form\JourneyListItem;
use OCA\OpenRegister\Service\Form\OwnedDraft;
use OCA\OpenRegister\Service\Lifecycle\FinalStateReference;
use OCA\OpenRegister\Service\LockoutStrike;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCA\OpenRegister\Service\Object\NotSuppliedEntry;
use OCA\OpenRegister\Service\PollIdentity;
use OCA\OpenRegister\Service\Relation\DeclaredProperty;
use OCA\OpenRegister\Service\SemanticTypeQuery;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorPath;
use OCA\OpenRegister\Service\TimeTracker\ClientSearch;
use OCA\OpenRegister\Service\TimeTracker\NewClient;
use OCA\OpenRegister\Service\ValidationChunkResult;
use OCA\OpenRegister\Service\View\ViewAlertLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScalarCarriersDirectTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string, 1: array<string, mixed>}>
     */
    public static function carriers(): array
    {
        return [
            'AccessFlags'           => [AccessFlags::class, ['rbac' => true, 'multitenancy' => false]],
            'PremisIdentifier'      => [PremisIdentifier::class, ['type' => 'UUID', 'value' => 'u-1']],
            'ResolvedInputs'        => [ResolvedInputs::class, ['declared' => ['age'], 'coerced' => ['age' => 42]]],
            'LockoutStrike'         => [LockoutStrike::class, ['attempts' => 3, 'key' => 'ip:10.0.0.1', 'event' => 'locked']],
            'PollIdentity'          => [PollIdentity::class, ['id' => 9, 'title' => 'Vergaderdatum', 'type' => 'datePoll']],
            'SemanticTypeQuery'     => [SemanticTypeQuery::class, ['uri' => 'https://schema.org/Person', 'consumingRegisterId' => null]],
            'DateSource'            => [DateSource::class, ['property' => null, 'label' => 'created']],
            'FixedValue'            => [FixedValue::class, ['property' => 'kanaal', 'value' => 'web']],
            'JourneyListItem'       => [JourneyListItem::class, ['index' => 2, 'values' => ['naam' => 'Kees']]],
            'DeclaredProperty'      => [DeclaredProperty::class, ['name' => 'parent', 'definition' => ['$ref' => 'case']]],
            'NewClient'             => [NewClient::class, ['name' => 'Gemeente Voorbeeld', 'uid' => 'admin']],
            'ClientSearch'          => [ClientSearch::class, ['uid' => 'admin', 'search' => 'voor']],
            'ReindexScope'          => [ReindexScope::class, ['registerId' => 4, 'schemaId' => null]],
            'ValidationChunkResult' => [ValidationChunkResult::class, ['index' => 1, 'startedAt' => 12.5, 'batches' => [[1, 2]]]],
            'OwnedDraft'            => [OwnedDraft::class, ['owner' => null, 'draftId' => 'd-7']],
            'NotSuppliedEntry'      => [NotSuppliedEntry::class, ['property' => 'bsn', 'reason' => 'withheld', 'object' => ['id' => 1]]],
            'ViewAlertLine'         => [ViewAlertLine::class, ['operator' => '>', 'threshold' => 10]],
            'SheetHeading'          => [SheetHeading::class, ['title' => 'Zaken', 'subtitle' => null, 'fontSize' => 14]],
            'ReportWidgetEntry'     => [ReportWidgetEntry::class, ['index' => 0, 'widget' => ['type' => 'kpi'], 'data' => null]],
            'DescriptorPath'        => [DescriptorPath::class, ['prefix' => 'components.schemas', 'depth' => 2]],
            'TableRef'              => [TableRef::class, ['name' => 'oc_openregister_view_1', 'isView' => true]],
            'FinalStateReference'   => [FinalStateReference::class, ['from' => 'case', 'field' => 'status', 'state' => 'closed']],
            'IndexedRule'           => [IndexedRule::class, ['index' => 'r-1', 'condition' => 'type == "besluit"', 'retention' => 'P10Y']],
            'MdtoMappingEntry'      => [MdtoMappingEntry::class, ['element' => 'naam', 'value' => ['Besluit']]],
        ];
    }

    #[DataProvider('carriers')]
    public function testHandsBackWhatItWasGivenAndRefusesAWrite(string $class, array $arguments): void
    {
        $carrier = new $class(...$arguments);

        foreach ($arguments as $property => $value) {
            $this->assertSame($value, $carrier->$property, $class.'::'.$property);
        }

        $first = array_key_first($arguments);
        $this->expectException(Error::class);
        $carrier->$first = $arguments[$first];
    }

    public function testClientSearchHasNoSearchByDefault(): void
    {
        $this->assertNull((new ClientSearch('admin'))->search);
    }
}
