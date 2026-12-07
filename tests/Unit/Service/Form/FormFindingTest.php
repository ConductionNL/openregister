<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FormFinding directly: its array shape and the 422 refusal that carries it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\Form\FormFinding;
use PHPUnit\Framework\TestCase;

class FormFindingTest extends TestCase
{
    public function testToArrayNamesPropertyCodeAndMessage(): void
    {
        $finding = new FormFinding(property: 'email', code: 'format', message: 'Geen geldig e-mailadres.');

        $this->assertSame(
            ['property' => 'email', 'code' => 'format', 'message' => 'Geen geldig e-mailadres.'],
            $finding->toArray()
        );
    }

    public function testRefusalIsA422CarryingOnlyThisFinding(): void
    {
        $finding = new FormFinding(property: 'kenteken', code: 'required', message: 'Vul het kenteken in.');

        $refusal = $finding->refusal();

        $this->assertInstanceOf(FormSubmitRefusedException::class, $refusal);
        $this->assertSame(422, $refusal->getStatus());
        $this->assertSame('Vul het kenteken in.', $refusal->getMessage());
        $this->assertSame([$finding->toArray()], $refusal->getFindings());
    }
}
