<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Rendering a recurrence property's next occurrences, directly: which
 * properties count, the key the occurrences land under and the count the
 * request may ask for.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Formats\ExtendedFieldTypeValidatorInterface;
use OCA\OpenRegister\Service\Object\RecurrenceOccurrences;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

class RecurrenceOccurrencesTest extends TestCase
{
    private function schema(array $properties): Schema
    {
        $schema = new Schema();
        $schema->setProperties($properties);

        return $schema;
    }

    private function request(mixed $count): IRequest
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->with('recurrenceOccurrences', null)->willReturn($count);

        return $request;
    }

    public function testAnObjectWithoutARecurrenceIsLeftAlone(): void
    {
        $data   = ['title' => 'Overleg', 'rule' => 'FREQ=DAILY'];
        $schema = $this->schema(['title' => ['type' => 'string'], 'rule' => ['type' => 'string']]);

        self::assertSame($data, (new RecurrenceOccurrences(null))->enrich($data, $schema));
    }

    public function testAnEmptyOrNonTextRuleCountsAsNone(): void
    {
        $schema = $this->schema(['rule' => ['type' => 'recurrence']]);

        self::assertSame(['rule' => ''], (new RecurrenceOccurrences(null))->enrich(['rule' => ''], $schema));
        self::assertSame(['rule' => ['FREQ=DAILY']], (new RecurrenceOccurrences(null))->enrich(['rule' => ['FREQ=DAILY']], $schema));
        self::assertSame([], (new RecurrenceOccurrences(null))->enrich([], $schema));
    }

    public function testOneRuleLandsUnderOccurrencesWithTheDefaultCount(): void
    {
        $schema = $this->schema(['rule' => ['type' => 'recurrence']]);

        $out = (new RecurrenceOccurrences(null))->enrich(['rule' => 'FREQ=DAILY'], $schema);

        self::assertSame('FREQ=DAILY', $out['rule']);
        self::assertArrayHasKey('_occurrences', $out);
        self::assertCount(ExtendedFieldTypeValidatorInterface::DEFAULT_OCCURRENCES, $out['_occurrences']);
    }

    public function testTheRequestSetsTheCount(): void
    {
        $schema = $this->schema(['rule' => ['type' => 'recurrence']]);

        $out = (new RecurrenceOccurrences($this->request('3')))->enrich(['rule' => 'FREQ=WEEKLY'], $schema);

        self::assertCount(3, $out['_occurrences']);
    }

    public function testANonNumericCountFallsBackToTheDefault(): void
    {
        $schema = $this->schema(['rule' => ['type' => 'recurrence']]);

        $out = (new RecurrenceOccurrences($this->request('many')))->enrich(['rule' => 'FREQ=DAILY'], $schema);

        self::assertCount(ExtendedFieldTypeValidatorInterface::DEFAULT_OCCURRENCES, $out['_occurrences']);
    }

    public function testTwoRulesEachGetTheirOwnKey(): void
    {
        $schema = $this->schema(['open' => ['type' => 'recurrence'], 'close' => ['type' => 'recurrence']]);

        $out = (new RecurrenceOccurrences($this->request(2)))->enrich(['open' => 'FREQ=DAILY', 'close' => 'FREQ=MONTHLY'], $schema);

        self::assertArrayNotHasKey('_occurrences', $out);
        self::assertCount(2, $out['open_occurrences']);
        self::assertCount(2, $out['close_occurrences']);
    }
}
