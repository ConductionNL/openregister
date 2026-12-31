<?php

/**
 * Unit test for the options of `occ openregister:registers:dedupe`.
 *
 * Pins the command's name, description and its three flags (name, mode and help
 * text, in declaration order), which configure() now reads from one list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\DedupeRegistersCommand;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use PHPUnit\Framework\TestCase;

/**
 * The dedupe command declares its name and flags as before.
 */
class DedupeRegistersCommandOptionsTest extends TestCase {

	/**
	 * Build the command over inert mappers.
	 *
	 * @return DedupeRegistersCommand The command.
	 */
	private function command(): DedupeRegistersCommand {
		return new DedupeRegistersCommand(
			new SchemaCatalog(
				$this->createMock(RegisterMapperInterface::class),
				$this->createMock(SchemaMapperInterface::class),
				$this->createMock(MagicMapperInterface::class)
			)
		);
	}//end command()

	/**
	 * The name and description stay the same.
	 *
	 * @return void
	 */
	public function testNameAndDescription(): void {
		$command = $this->command();

		self::assertSame('openregister:registers:dedupe', $command->getName());
		self::assertSame(
			'Detect and merge duplicate registers sharing a slug (keeps the lowest-id canonical register).',
			$command->getDescription()
		);
	}//end testNameAndDescription()

	/**
	 * The three flags are declared in order, take no value, have no shortcut and keep their help text.
	 *
	 * @return void
	 */
	public function testFlagsInOrderWithoutValues(): void {
		$options = $this->command()->getDefinition()->getOptions();

		self::assertSame(['apply', 'dry-run', 'force'], array_keys($options));
		foreach ($options as $option) {
			self::assertFalse($option->acceptValue(), $option->getName().' takes no value');
			self::assertNull($option->getShortcut(), $option->getName().' has no shortcut');
		}

		self::assertSame(
			'Actually delete the duplicate registers. Without this flag the command runs in '
			.'dry-run mode and only reports what it WOULD delete.',
			$options['apply']->getDescription()
		);
		self::assertSame(
			'Report duplicates without deleting anything (this is the default; kept for clarity)',
			$options['dry-run']->getDescription()
		);
		self::assertSame(
			'Also delete duplicate registers that still own objects (DANGEROUS — drops those objects). '
			.'Has no effect without --apply.',
			$options['force']->getDescription()
		);
	}//end testFlagsInOrderWithoutValues()
}//end class
