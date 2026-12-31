<?php

/**
 * TriggerLookupTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Flow\TriggerLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A trigger lookup narrows the flows by the register and schema it names, and by nothing it leaves out or empty.
 */
#[CoversClass(\OCA\OpenRegister\Db\Flow\TriggerLookup::class)]
class TriggerLookupTest extends TestCase {

	public function testARegisterAndSchemaAreBothSubjectColumns(): void {
		$lookup = new TriggerLookup(trigger: 'object.created', register: '5', schema: 'dossiers', organisation: 'org-1');

		$this->assertSame(['trigger_register' => '5', 'trigger_schema' => 'dossiers'], $lookup->subjectColumns());
	}//end testARegisterAndSchemaAreBothSubjectColumns()

	public function testOnlyTheGivenSubjectIsAColumn(): void {
		$this->assertSame(['trigger_schema' => 'dossiers'], (new TriggerLookup(trigger: 'object.created', schema: 'dossiers'))->subjectColumns());
		$this->assertSame(['trigger_register' => '5'], (new TriggerLookup(trigger: 'object.created', register: '5'))->subjectColumns());
	}//end testOnlyTheGivenSubjectIsAColumn()

	public function testAnEmptyOrMissingSubjectIsNoColumn(): void {
		$this->assertSame([], (new TriggerLookup(trigger: 'object.created'))->subjectColumns());
		$this->assertSame([], (new TriggerLookup(trigger: 'object.created', register: '', schema: ''))->subjectColumns());
	}//end testAnEmptyOrMissingSubjectIsNoColumn()

	public function testTheConstructorKeepsWhatItWasGiven(): void {
		$lookup = new TriggerLookup(trigger: 'cron', register: '5', schema: 'dossiers', organisation: 'org-1');

		$this->assertSame('cron', $lookup->trigger);
		$this->assertSame('org-1', $lookup->organisation);
	}//end testTheConstructorKeepsWhatItWasGiven()
}//end class
