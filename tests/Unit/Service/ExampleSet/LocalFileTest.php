<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LocalFile directly: an example-set file entry, with no tags by default.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\LocalFile;
use PHPUnit\Framework\TestCase;

class LocalFileTest extends TestCase
{
    public function testCarriesPathShareAndTags(): void
    {
        $file = new LocalFile('files/besluit.pdf', true, ['besluit']);

        $this->assertSame('files/besluit.pdf', $file->path);
        $this->assertTrue($file->share);
        $this->assertSame(['besluit'], $file->tags);
    }

    public function testTagsDefaultToNone(): void
    {
        $this->assertSame([], (new LocalFile('a.txt', false))->tags);
    }
}
