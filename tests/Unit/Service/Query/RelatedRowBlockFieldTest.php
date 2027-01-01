<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * RelatedRowBlockField::label directly: the path with the field name in
 * brackets, as a refusal names it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Query\RelatedRowBlockField;
use PHPUnit\Framework\TestCase;

class RelatedRowBlockFieldTest extends TestCase
{
    public function testLabelIsPathWithNameInBrackets(): void
    {
        $this->assertSame('blocks.0.fields[title]', (new RelatedRowBlockField(name: 'title', path: 'blocks.0.fields'))->label());
    }
}
