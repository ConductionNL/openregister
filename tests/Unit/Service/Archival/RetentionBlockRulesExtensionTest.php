<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archivering-vernietiging/spec.md#scenario-bulk-extend-archiefactiedatum
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\RetentionBlockRules;
use PHPUnit\Framework\TestCase;

/**
 * Extending a record's archiefactiedatum keeps the date it had before.
 */
class RetentionBlockRulesExtensionTest extends TestCase {

	/**
	 * The first extension moves the date on and keeps the date it replaced.
	 *
	 * @return void
	 */
	public function testTheFirstExtensionKeepsTheOriginalDate(): void {
		$retention = (new RetentionBlockRules())->withExtendedActionDate(retention: ['archiefactiedatum' => '2030-01-15'], extensionPeriod: 'P2Y');

		$this->assertSame(expected: '2032-01-15', actual: $retention['archiefactiedatum']);
		$this->assertSame(expected: '2030-01-15', actual: $retention['originalArchiefactiedatum']);
	}//end testTheFirstExtensionKeepsTheOriginalDate()

	/**
	 * A second extension moves the date on again and keeps the first original.
	 *
	 * @return void
	 */
	public function testASecondExtensionKeepsTheFirstOriginal(): void {
		$rules = new RetentionBlockRules();

		$once  = $rules->withExtendedActionDate(retention: ['archiefactiedatum' => '2030-01-15'], extensionPeriod: 'P2Y');
		$twice = $rules->withExtendedActionDate(retention: $once, extensionPeriod: 'P6M');

		$this->assertSame(expected: '2032-07-15', actual: $twice['archiefactiedatum']);
		$this->assertSame(expected: '2030-01-15', actual: $twice['originalArchiefactiedatum']);
	}//end testASecondExtensionKeepsTheFirstOriginal()
}//end class
