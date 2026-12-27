<?php

/**
 * Unit tests for ExpiryDeclarationFaults: the messages for a faulty expiry block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Retention
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use OCA\OpenRegister\Service\Retention\ExpiryDeclarationFaults;
use PHPUnit\Framework\TestCase;

/**
 * A valid or absent block has no faults; each fault is named in its own message.
 */
final class ExpiryDeclarationFaultsTest extends TestCase {

	/**
	 * The schema properties every case checks against.
	 *
	 * @var array<string, mixed>
	 */
	private const PROPERTIES = ['name' => ['type' => 'string'], 'fate' => ['type' => 'string']];

	/**
	 * An absent block and a valid block have no faults.
	 *
	 * @return void
	 */
	public function testAbsentAndValidBlocksHaveNoFaults(): void {
		$faults = new ExpiryDeclarationFaults();

		self::assertSame([], $faults->of(block: null, properties: self::PROPERTIES));
		self::assertSame(
			[],
			$faults->of(block: ['action' => 'anonymise', 'keep' => ['name'], 'actionField' => 'fate'], properties: self::PROPERTIES)
		);
	}//end testAbsentAndValidBlocksHaveNoFaults()

	/**
	 * A block that is not an object is refused as a whole.
	 *
	 * @return void
	 */
	public function testABlockThatIsNotAnObjectIsRefused(): void {
		self::assertSame(['expiry must be an object with an action.'], (new ExpiryDeclarationFaults())->of(block: 'delete', properties: []));
	}//end testABlockThatIsNotAnObjectIsRefused()

	/**
	 * Every fault in one block is reported, in the order action, keep, actionField.
	 *
	 * @return void
	 */
	public function testEveryFaultIsReportedInOrder(): void {
		$faults = (new ExpiryDeclarationFaults())->of(
			block: ['action' => 'shred', 'keep' => ['name', 'ghost', ['x']], 'actionField' => 'missing'],
			properties: self::PROPERTIES
		);

		self::assertSame(
			[
				'expiry.action "shred" is not allowed; use one of: delete, anonymise, archive, keep_indefinite.',
				'expiry.keep names "ghost", which is not a property of this schema.',
				'expiry.keep names "array", which is not a property of this schema.',
				'expiry.actionField names "missing", which is not a property of this schema.',
			],
			$faults
		);
	}//end testEveryFaultIsReportedInOrder()

	/**
	 * A keep that is not a list, and an action that is not text, get their own messages.
	 *
	 * @return void
	 */
	public function testMalformedKeepAndActionAreNamed(): void {
		$faults = (new ExpiryDeclarationFaults())->of(block: ['action' => ['delete'], 'keep' => ['a' => 'name']], properties: self::PROPERTIES);

		self::assertSame(
			[
				'expiry.action "array" is not allowed; use one of: delete, anonymise, archive, keep_indefinite.',
				'expiry.keep must be a list of property names.',
			],
			$faults
		);
	}//end testMalformedKeepAndActionAreNamed()
}//end class
