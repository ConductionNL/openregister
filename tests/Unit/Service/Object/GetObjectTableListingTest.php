<?php

/**
 * Unit tests for GetObjectTableListing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Object\GetObjectTableListing;
use OCA\OpenRegister\Service\Object\ObjectListRequest;
use OCA\OpenRegister\Service\Object\ReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * GetObjectTableListing builds the listing request of an object list and hands it to the finder.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(GetObjectTableListing::class)]
#[UsesClass(MagicListRequest::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(ObjectListRequest::class)]
#[UsesClass(ReadScope::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
final class GetObjectTableListingTest extends TestCase
{

    /**
     * The request the finder last received.
     *
     * @var MagicListRequest|null
     */
    private ?MagicListRequest $seen = null;

    /**
     * A listing whose finder records the request and answers with two rows.
     *
     * @return GetObjectTableListing
     */
    private function listing(): GetObjectTableListing
    {
        $finder = $this->createMock(MagicObjectFinderInterface::class);
        $finder->expects($this->once())
            ->method('findAllListed')
            ->willReturnCallback(
                function (MagicListRequest $request): array {
                    $this->seen = $request;
                    return [['id' => 'a'], ['id' => 'b']];
                }
            );

        return new GetObjectTableListing(finder: $finder);
    }//end listing()

    /**
     * The caller's query, with filters, sort and search set.
     *
     * @return ListQuery
     */
    private static function query(): ListQuery
    {
        return new ListQuery(limit: 25, offset: 50, filters: ['status' => 'open'], sort: ['title' => 'ASC'], search: 'waag');
    }//end query()

    /**
     * The finder's answer is returned unchanged, and the table is the scope's register and schema.
     *
     * @return void
     */
    public function testListReadsTheScopesTableAndReturnsTheFindersRows(): void
    {
        $register = new Register();
        $schema   = new Schema();
        $request  = new ObjectListRequest(query: self::query(), scope: new ReadScope(register: $register, schema: $schema));

        $rows = $this->listing()->list(request: $request, posture: ['_rbac' => true, '_multitenancy' => true]);

        $this->assertSame([['id' => 'a'], ['id' => 'b']], $rows);
        $this->assertInstanceOf(RegisterSchema::class, $this->seen->table);
        $this->assertSame($register, $this->seen->table->register);
        $this->assertSame($schema, $this->seen->table->schema);
    }//end testListReadsTheScopesTableAndReturnsTheFindersRows()

    /**
     * A scope without a register, or without a schema, lists across tables (no table).
     *
     * @return void
     */
    public function testAnOpenRegisterOrSchemaListsWithoutATable(): void
    {
        $openRegister = new ObjectListRequest(scope: new ReadScope(schema: new Schema()));
        $this->listing()->list(request: $openRegister, posture: ['_rbac' => true, '_multitenancy' => true]);
        $this->assertNull($this->seen->table);

        $openSchema = new ObjectListRequest(scope: new ReadScope(register: new Register()));
        $this->listing()->list(request: $openSchema, posture: ['_rbac' => true, '_multitenancy' => true]);
        $this->assertNull($this->seen->table);
    }//end testAnOpenRegisterOrSchemaListsWithoutATable()

    /**
     * The RBAC and multitenancy posture is added to the filters; page, sort and search pass through.
     *
     * @return void
     */
    public function testThePostureIsThreadedIntoTheFilters(): void
    {
        $this->listing()->list(request: new ObjectListRequest(query: self::query()), posture: ['_rbac' => false, '_multitenancy' => true]);

        $query = $this->seen->query;
        $this->assertSame(['status' => 'open', '_rbac' => false, '_multitenancy' => true], $query->filters);
        $this->assertSame(25, $query->limit);
        $this->assertSame(50, $query->offset);
        $this->assertSame(['title' => 'ASC'], $query->sort);
        $this->assertSame('waag', $query->search);
    }//end testThePostureIsThreadedIntoTheFilters()

    /**
     * The caller's posture overrides an `_rbac` or `_multitenancy` key already in the filters.
     *
     * @return void
     */
    public function testThePostureOverridesFilterKeysOfTheSameName(): void
    {
        $query = new ListQuery(filters: ['_rbac' => true, '_multitenancy' => true]);
        $this->listing()->list(request: new ObjectListRequest(query: $query), posture: ['_rbac' => false, '_multitenancy' => false]);

        $this->assertSame(['_rbac' => false, '_multitenancy' => false], $this->seen->query->filters);
    }//end testThePostureOverridesFilterKeysOfTheSameName()

    /**
     * The selection's ids and used objects restrict the listing.
     *
     * @return void
     */
    public function testTheSelectionIsPassedOn(): void
    {
        $request = new ObjectListRequest(selection: new ObjectSelection(ids: ['u1', 'u2'], uses: 'u9'));
        $this->listing()->list(request: $request, posture: ['_rbac' => true, '_multitenancy' => true]);

        $this->assertSame(['u1', 'u2'], $this->seen->ids);
        $this->assertSame('u9', $this->seen->uses);
    }//end testTheSelectionIsPassedOn()
}//end class
