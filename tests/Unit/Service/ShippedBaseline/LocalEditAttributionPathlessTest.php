<?php

/**
 * A divergence that names no path is never attributed to an edit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;
use OCA\OpenRegister\Service\ShippedBaseline\LocalEditAttribution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(LocalEditAttribution::class)]
final class LocalEditAttributionPathlessTest extends TestCase {

	public function testADivergenceWithoutAPathKeepsNoAttribution(): void {
		$history = $this->createMock(SchemaEditHistoryInterface::class);
		$history->method('recentEdits')->willReturn(
			[['user' => 'noor', 'userName' => 'Noor', 'at' => '2026-12-02T09:30:00+00:00', 'cause' => 'person', 'paths' => ['']]]
		);

		$divergences = [['change' => 'changed'], ['path' => '', 'change' => 'added']];

		$this->assertSame(
			$divergences,
			(new LocalEditAttribution(history: $history, logger: new NullLogger()))->attribute(schemaId: 4, divergences: $divergences)
		);
	}//end testADivergenceWithoutAPathKeepsNoAttribution()
}//end class
