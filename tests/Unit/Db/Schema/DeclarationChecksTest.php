<?php

/**
 * DeclarationChecksTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\ConfigurationEntryRules;
use OCA\OpenRegister\Db\Schema\DeclarationChecks;
use OCA\OpenRegister\Db\Schema\ShaclConfigurationException;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle carries both checks to the configuration rules, and a rule
 * without a bundle checks the blocks' shape only.
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\DeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclValuePath::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ShaclConfigurationException::class)]
class DeclarationChecksTest extends TestCase
{

	/**
	 * Each check comes back as given, and an empty bundle has neither.
	 *
	 * @return void
	 */
	public function testTheBundleCarriesBothChecks(): void {
		$dates  = $this->createMock(originalClassName: CalendarDateDeclarationCheckInterface::class);
		$bodies = $this->createMock(originalClassName: ShaclShapesBodyCheckInterface::class);

		$checks = new DeclarationChecks(calendarDates: $dates, shapesBodies: $bodies);

		$this->assertSame(expected: $dates, actual: $checks->calendarDates());
		$this->assertSame(expected: $bodies, actual: $checks->shapesBodies());
		$this->assertNull(actual: (new DeclarationChecks())->calendarDates());
		$this->assertNull(actual: (new DeclarationChecks())->shapesBodies());
	}//end testTheBundleCarriesBothChecks()

	/**
	 * The body check in the bundle reaches the shacl rule on a save.
	 *
	 * @return void
	 */
	public function testTheBodyCheckReachesTheShaclRule(): void {
		$bodies = $this->createMock(originalClassName: ShaclShapesBodyCheckInterface::class);
		$bodies->expects($this->once())->method('refuseUnparseable')
			->with(['uuid' => 'a', 'title' => 'T', 'format' => 'turtle', 'body' => 'x', 'sha256' => str_repeat('a', 64), 'shapeCount' => 1, 'targetIris' => ['https://e.org/C'], 'source' => ['kind' => 'upload']], 'shapes.0')
			->willThrowException(new ShaclConfigurationException(errorCode: 'shapes_parse_failed', why: ['message' => 'no']));

		$rules = new ConfigurationEntryRules(properties: [], checks: new DeclarationChecks(shapesBodies: $bodies));

		$this->expectException(exception: ShaclConfigurationException::class);
		$rules->validateConfigurationEntry(key: 'shacl', value: ['shapes' => [['uuid' => 'a', 'title' => 'T', 'format' => 'turtle', 'body' => 'x', 'sha256' => str_repeat('a', 64), 'shapeCount' => 1, 'targetIris' => ['https://e.org/C'], 'source' => ['kind' => 'upload']]]]);
	}//end testTheBodyCheckReachesTheShaclRule()
}//end class
