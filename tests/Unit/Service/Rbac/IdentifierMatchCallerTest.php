<?php

/**
 * Unit tests for IdentifierMatchCaller.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\IdentifierMatchCaller;
use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdentifierMatchCaller::class)]
#[UsesClass(IdentifierMatchReveal::class)]
#[UsesClass(RevealCollector::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealScope::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class IdentifierMatchCallerTest extends TestCase {

	public function testTheCallerKeepsTheUserAndTheApp(): void {
		$caller = new IdentifierMatchCaller('anna', 'pipelinq');

		$this->assertSame('anna', $caller->userId);
		$this->assertSame('pipelinq', $caller->callingApp);
	}//end testTheCallerKeepsTheUserAndTheApp()

	public function testACallWithoutAUserOrAnAppIsRecordedWithBothEmpty(): void {
		$collector = new RevealCollector();
		$collector->recordIdentifierMatch(new IdentifierMatchReveal(new IdentifierMatchCaller('', ''), 'bsn', 'burgerservicenummer', ['u-1']));

		$rows = $collector->take();
		$this->assertCount(1, $rows);
		$row = array_values($rows)[0];
		$this->assertSame('', $row['user']);
		$this->assertSame('', $row['match']['callingApp']);
		$this->assertSame(1, $row['match']['matched']);
	}//end testACallWithoutAUserOrAnAppIsRecordedWithBothEmpty()
}//end class
