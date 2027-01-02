<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The plain file-settings defaults, moved into file-settings-defaults.json: every key is
 * there in the order the settings screen reads it, and the blocks other classes own are
 * left as placeholders for FileSettingsHandler to fill in.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use PHPUnit\Framework\TestCase;

final class FileSettingsDefaultsFileTest extends TestCase
{
    private function defaults(): array
    {
        $path = __DIR__ . '/../../../../lib/Service/Settings/file-settings-defaults.json';

        return json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
    }

    public function testTheBlocksOtherClassesOwnArePlaceholders(): void
    {
        $defaults = $this->defaults();

        foreach ([FileSettingsHandler::TEXT_EXTRACTION_KEY, FileSettingsHandler::ANONYMISATION_KEY, FileSettingsHandler::ARCHIVE_KEY, FileSettingsHandler::UPLOAD_KEY] as $key) {
            $this->assertArrayHasKey($key, $defaults);
            $this->assertNull($defaults[$key], $key);
        }
    }

    public function testThePlainDefaultsKeepTheirValuesAndOrder(): void
    {
        $defaults = $this->defaults();

        $this->assertSame(['vectorizationEnabled', 'provider', 'chunkingStrategy'], array_slice(array_keys($defaults), 0, 3));
        $this->assertSame('upload', array_key_last($defaults));
        $this->assertCount(24, $defaults);
        $this->assertSame(1000, $defaults['chunkSize']);
        $this->assertSame('auto', $defaults['entityRecognitionMethod']);
        $this->assertFalse($defaults['openAnonymiserPasswordSet']);
        $this->assertContains('pdf', $defaults['enabledFileTypes']);
    }
}
