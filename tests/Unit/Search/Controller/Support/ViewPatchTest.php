<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A saved-view create or update body, read directly: where the query comes
 * from, what presentation and sharing it carries and which field is missing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Controller\Support\ViewPatch;
use PHPUnit\Framework\TestCase;

class ViewPatchTest extends TestCase
{
    private function patch(array $data): ViewPatch
    {
        $patch       = new ViewPatch();
        $patch->data = $data;

        return $patch;
    }

    public function testItStartsEmpty(): void
    {
        $patch = new ViewPatch();

        self::assertSame(['', null, []], [$patch->id, $patch->view, $patch->data]);
        self::assertNull($patch->query());
        self::assertNull($patch->presentation());
        self::assertNull($patch->shares());
    }

    public function testAConfigurationBecomesAFullQueryWithDefaults(): void
    {
        self::assertSame(
            ['registers' => [3], 'schemas' => [], 'source' => 'auto', 'searchTerms' => ['woo'], 'facetFilters' => [], 'enabledFacets' => []],
            $this->patch(['configuration' => ['registers' => [3], 'searchTerms' => ['woo'], 'other' => 'dropped']])->query()
        );
    }

    public function testAConfigurationWinsOverAQuery(): void
    {
        $query = $this->patch(['configuration' => ['source' => 'database'], 'query' => ['registers' => [9]]])->query();

        self::assertSame('database', $query['source']);
        self::assertSame([], $query['registers']);
    }

    public function testAQueryIsTakenAsGivenAndANonArrayIsNone(): void
    {
        self::assertSame(['registers' => [9]], $this->patch(['query' => ['registers' => [9]]])->query());
        self::assertNull($this->patch(['query' => 'registers=9', 'configuration' => 'x'])->query());
    }

    public function testPresentationOnlyAsAnArray(): void
    {
        self::assertSame(['layout' => 'cards'], $this->patch(['presentation' => ['layout' => 'cards']])->presentation());
        self::assertNull($this->patch(['presentation' => 'cards'])->presentation());
    }

    public function testSharesAreNullWhenAbsentOrNullAndKeptOtherwise(): void
    {
        self::assertNull($this->patch(['sharedWith' => null])->shares());
        self::assertSame([], $this->patch(['sharedWith' => []])->shares());
        self::assertSame(['group:redactie'], $this->patch(['sharedWith' => ['group:redactie']])->shares());
    }

    public function testTheNameIsRequiredFirstThenAQuery(): void
    {
        self::assertSame('View name is required', $this->patch([])->missingField());
        self::assertSame('View name is required', $this->patch(['name' => '', 'query' => []])->missingField());
        self::assertSame('View query or configuration is required', $this->patch(['name' => 'Mijn zaken'])->missingField());
        self::assertNull($this->patch(['name' => 'Mijn zaken', 'query' => []])->missingField());
        self::assertNull($this->patch(['name' => 'Mijn zaken', 'configuration' => []])->missingField());
    }
}
