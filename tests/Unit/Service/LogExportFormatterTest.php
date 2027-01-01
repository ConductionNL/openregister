<?php

/**
 * LogExportFormatter turns audit entries into export rows and renders them in each format.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Service\LogExportFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rows are picked from the entries by the export config, and rendering keeps every row.
 */
#[CoversClass(LogExportFormatter::class)]
class LogExportFormatterTest extends TestCase
{
    /**
     * One audit entry as the log hands it over.
     *
     * @param array<string, mixed> $extra Fields to add or replace.
     *
     * @return array<string, mixed>
     */
    private function entry(array $extra=[]): array
    {
        return array_merge(
            [
                'id'       => 7,
                'uuid'     => 'u-7',
                'action'   => 'update',
                'user'     => 'anna',
                'changed'  => ['title' => 'new'],
                'session'  => 's1',
                'ipAddress' => '10.0.0.1',
            ],
            $extra
        );
    }//end entry()

    /**
     * By default the changes are included, serialised, and the metadata is left out.
     *
     * @return void
     */
    public function testRowsIncludeChangesAndLeaveMetadataOutByDefault(): void
    {
        $rows = (new LogExportFormatter())->rows(entries: [$this->entry()], config: []);

        $this->assertSame(expected: '{"title":"new"}', actual: $rows[0]['changes']);
        $this->assertSame(expected: 'anna', actual: $rows[0]['user']);
        $this->assertSame(expected: '', actual: $rows[0]['hash']);
        $this->assertArrayNotHasKey(key: 'session', array: $rows[0]);
    }//end testRowsIncludeChangesAndLeaveMetadataOutByDefault()

    /**
     * The config switches the changes off and the metadata on.
     *
     * @return void
     */
    public function testRowsFollowTheIncludeFlags(): void
    {
        $rows = (new LogExportFormatter())->rows(
            entries: [$this->entry()],
            config: ['includeChanges' => false, 'includeMetadata' => true]
        );

        $this->assertArrayNotHasKey(key: 'changes', array: $rows[0]);
        $this->assertSame(expected: 's1', actual: $rows[0]['session']);
        $this->assertSame(expected: '10.0.0.1', actual: $rows[0]['ipAddress']);
        $this->assertSame(expected: '', actual: $rows[0]['version']);
    }//end testRowsFollowTheIncludeFlags()

    /**
     * A settings change adds the setting and its diff to every row, so the CSV keeps one header.
     *
     * @return void
     */
    public function testSettingsChangesAddSettingAndDiffColumnsToEveryRow(): void
    {
        $settings = $this->entry(
            extra: [
                'action'  => 'settings.update',
                'changed' => ['app' => 'openregister', 'key' => 'mode', 'old' => null, 'new' => 'fast'],
            ]
        );
        $import   = $this->entry(
            extra: [
                'action'  => 'settings.import',
                'changed' => ['app' => 'openregister', 'keysOverwritten' => 3],
            ]
        );

        $rows = (new LogExportFormatter())->rows(entries: [$settings, $this->entry(), $import], config: []);

        $this->assertSame(expected: 'openregister mode', actual: $rows[0]['setting']);
        $this->assertSame(expected: '(not set) -> fast', actual: $rows[0]['diff']);
        $this->assertSame(expected: '', actual: $rows[1]['setting']);
        $this->assertSame(expected: '', actual: $rows[1]['diff']);
        $this->assertSame(expected: 'openregister', actual: $rows[2]['setting']);
        $this->assertSame(expected: 'import, keys overwritten: 3', actual: $rows[2]['diff']);
    }//end testSettingsChangesAddSettingAndDiffColumnsToEveryRow()

    /**
     * Without a settings change no extra columns appear.
     *
     * @return void
     */
    public function testNoSettingColumnsWithoutASettingsChange(): void
    {
        $rows = (new LogExportFormatter())->rows(entries: [$this->entry()], config: []);

        $this->assertArrayNotHasKey(key: 'setting', array: $rows[0]);
        $this->assertArrayNotHasKey(key: 'diff', array: $rows[0]);
    }//end testNoSettingColumnsWithoutASettingsChange()

    /**
     * CSV carries one header from the first row and one line per row.
     *
     * @return void
     */
    public function testCsvHasOneHeaderAndOneLinePerRow(): void
    {
        $file = (new LogExportFormatter())->render(
            format: 'CSV',
            rows: [['id' => 1, 'user' => 'anna'], ['id' => 2, 'user' => 'bob']]
        );

        $this->assertSame(expected: 'text/csv', actual: $file['contentType']);
        $this->assertMatchesRegularExpression(pattern: '/^audit_trails_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.csv$/', string: $file['filename']);
        $this->assertSame(expected: ['id,user', '1,anna', '2,bob'], actual: explode("\n", trim($file['content'])));
    }//end testCsvHasOneHeaderAndOneLinePerRow()

    /**
     * No rows give an empty CSV file, not a header-only one.
     *
     * @return void
     */
    public function testCsvOfNoRowsIsEmpty(): void
    {
        $file = (new LogExportFormatter())->render(format: 'csv', rows: []);

        $this->assertSame(expected: '', actual: $file['content']);
    }//end testCsvOfNoRowsIsEmpty()

    /**
     * JSON keeps every row and field.
     *
     * @return void
     */
    public function testJsonKeepsEveryRow(): void
    {
        $rows = [['id' => 1], ['id' => 2]];
        $file = (new LogExportFormatter())->render(format: 'json', rows: $rows);

        $this->assertSame(expected: 'application/json', actual: $file['contentType']);
        $this->assertSame(expected: $rows, actual: json_decode($file['content'], true));
    }//end testJsonKeepsEveryRow()

    /**
     * XML gets one auditTrail element per row, with unsafe key characters replaced and values escaped.
     *
     * @return void
     */
    public function testXmlWritesOneElementPerRowWithSafeNames(): void
    {
        $file = (new LogExportFormatter())->render(format: 'xml', rows: [['user name' => 'a&b'], ['user name' => 'c']]);
        $xml  = simplexml_load_string($file['content']);

        $this->assertSame(expected: 'application/xml', actual: $file['contentType']);
        $this->assertCount(expectedCount: 2, haystack: $xml->auditTrail);
        $this->assertSame(expected: 'a&b', actual: (string) $xml->auditTrail[0]->user_name);
        $this->assertSame(expected: 'c', actual: (string) $xml->auditTrail[1]->user_name);
    }//end testXmlWritesOneElementPerRowWithSafeNames()

    /**
     * Text export numbers its entries from one and shows N/A for a missing value.
     *
     * @return void
     */
    public function testTxtNumbersEntriesAndMarksMissingValues(): void
    {
        $file = (new LogExportFormatter())->render(format: 'txt', rows: [['user' => 'anna', 'hash' => null], ['user' => 'bob']]);

        $this->assertSame(expected: 'text/plain', actual: $file['contentType']);
        $this->assertStringContainsString(needle: 'Entry #1', haystack: $file['content']);
        $this->assertStringContainsString(needle: 'Entry #2', haystack: $file['content']);
        $this->assertStringContainsString(needle: "User: anna\nHash: N/A\n", haystack: $file['content']);
    }//end testTxtNumbersEntriesAndMarksMissingValues()

    /**
     * A format the formatter does not know is refused.
     *
     * @return void
     */
    public function testAnUnknownFormatIsRefused(): void
    {
        $this->expectException(exception: InvalidArgumentException::class);
        $this->expectExceptionMessage(message: 'Unsupported export format: pdf');

        (new LogExportFormatter())->render(format: 'pdf', rows: []);
    }//end testAnUnknownFormatIsRefused()
}//end class
