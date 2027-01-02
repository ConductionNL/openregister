<?php

/**
 * Tests for HandoffReplay.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Service\Handoff\HandoffAuditWriter;
use OCA\OpenRegister\Service\Handoff\HandoffExecutionInterface;
use OCA\OpenRegister\Service\Handoff\HandoffReplay;
use PHPUnit\Framework\TestCase;

/**
 * The replay bundle hands back the execution and the audit writer it was given.
 */
class HandoffReplayTest extends TestCase
{

    /**
     * The bundle carries its two collaborators.
     *
     * @return void
     */
    public function testReplayCarriesItsCollaborators(): void
    {
        // HandoffAuditWriter is final; identity is all this test checks, so its collaborators are not needed.
        $auditWriter = (new \ReflectionClass(HandoffAuditWriter::class))->newInstanceWithoutConstructor();
        $handoffs    = $this->createMock(HandoffExecutionInterface::class);

        $replay = new HandoffReplay(auditWriter: $auditWriter, handoffs: $handoffs);

        self::assertSame($auditWriter, $replay->auditWriter);
        self::assertSame($handoffs, $replay->handoffs);

    }//end testReplayCarriesItsCollaborators()
}//end class
