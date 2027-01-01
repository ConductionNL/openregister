<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How one contact match is shaped for the client: its uuid, its register and
 * schema with their titles (or "Unknown" when they cannot be read), a title
 * from the first naming field present, the query's match type and confidence,
 * and only the scalar, non-metadata properties.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ContactMatchFormatter;
use OCA\OpenRegister\Service\ContactMatchingMappers;
use OCA\OpenRegister\Service\ContactMatchQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ContactMatchFormatterTest extends TestCase
{
    /** @var SchemaMapper&MockObject */
    private SchemaMapper $schemas;

    /** @var RegisterMapper&MockObject */
    private RegisterMapper $registers;

    /** @var ContactMatchFormatter The formatter under test. */
    private ContactMatchFormatter $formatter;

    protected function setUp(): void
    {
        $this->schemas   = $this->createMock(SchemaMapper::class);
        $this->registers = $this->createMock(RegisterMapper::class);
        $this->formatter = new ContactMatchFormatter(new ContactMatchingMappers($this->schemas, $this->registers));
    }

    private function query(): ContactMatchQuery
    {
        return (new ContactMatchQuery(searchTerm: 'jan@example.nl', matchType: 'email'))->withScoring(confidence: 0.8, exactMatch: true);
    }

    public function testAMatchCarriesItsRegisterSchemaTitleAndScore(): void
    {
        $schema = new Schema();
        $schema->setTitle('Persoon');
        $register = new Register();
        $register->setTitle('Klanten');
        $this->schemas->expects(self::once())->method('find')->with(4)->willReturn($schema);
        $this->registers->expects(self::once())->method('find')->with(2)->willReturn($register);

        $match = $this->formatter->formatMatch(
            [
                '@self' => ['uuid' => 'obj-1', 'register' => '2', 'schema' => '4'],
                'naam'  => 'Jan Jansen',
                'email' => 'jan@example.nl',
            ],
            $this->query()
        );

        self::assertSame('obj-1', $match['uuid']);
        self::assertSame(['id' => 2, 'title' => 'Klanten'], $match['register']);
        self::assertSame(['id' => 4, 'title' => 'Persoon'], $match['schema']);
        self::assertSame('Jan Jansen', $match['title']);
        self::assertSame('email', $match['matchType']);
        self::assertSame(0.8, $match['confidence']);
        self::assertFalse($match['cached']);
    }

    public function testAnUnreadableRegisterOrSchemaIsUnknownButKeepsItsId(): void
    {
        $this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
        $this->registers->method('find')->willThrowException(new DoesNotExistException('gone'));

        $match = $this->formatter->formatMatch(['@self' => ['uuid' => 'obj-1', 'register' => 2, 'schema' => 4]], $this->query());

        self::assertSame(['id' => 2, 'title' => 'Unknown'], $match['register']);
        self::assertSame(['id' => 4, 'title' => 'Unknown'], $match['schema']);
    }

    public function testWithoutMetadataRegisterAndSchemaAreEmptyAndNotLookedUp(): void
    {
        $this->schemas->expects(self::never())->method('find');
        $this->registers->expects(self::never())->method('find');

        $match = $this->formatter->formatMatch(['uuid' => 'flat-1', 'name' => 'Acme'], $this->query());

        self::assertSame([], $match['register']);
        self::assertSame([], $match['schema']);
        self::assertSame('flat-1', $match['uuid'], 'a flat result carries its uuid at the top');
    }

    public static function titles(): array
    {
        return [
            'title first'        => [['title' => 'T', 'naam' => 'N', 'name' => 'M'], 'T'],
            'then naam'          => [['naam' => 'N', 'name' => 'M'], 'N'],
            'then name'          => [['name' => 'M', '@self' => ['uuid' => 'u-1']], 'M'],
            'then the uuid'      => [['@self' => ['uuid' => 'u-1']], 'u-1'],
            'otherwise Unknown'  => [[], 'Unknown'],
        ];
    }

    #[DataProvider('titles')]
    public function testTheTitleIsTheFirstNamingFieldPresent(array $result, string $title): void
    {
        self::assertSame($title, $this->formatter->formatMatch($result, $this->query())['title']);
    }

    public function testOnlyScalarPropertiesWithoutAMetadataPrefixAreKept(): void
    {
        $match = $this->formatter->formatMatch(
            [
                '@self'   => ['uuid' => 'obj-1'],
                '_score'  => 3.2,
                'email'   => 'jan@example.nl',
                'age'     => 42,
                'active'  => true,
                'address' => ['street' => 'Dorpsstraat'],
                'note'    => null,
            ],
            $this->query()
        );

        self::assertSame(['email' => 'jan@example.nl', 'age' => 42, 'active' => true], $match['properties']);
        self::assertSame('', $this->formatter->formatMatch([], $this->query())['uuid'], 'no uuid anywhere is an empty one');
    }
}
