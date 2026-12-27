<?php

/**
 * The changed block RevealFlusher writes to the audit trail for a reveal entry: a property, a process run or an identifier match.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Characterisation of RevealFlusher::changedFor().
 */
class RevealFlusherChangedForTest extends TestCase {

	/**
	 * The changed block of an entry.
	 *
	 * @param array<string, mixed> $entry The reveal entry.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function changedOf(array $entry): array {
		return (new ReflectionMethod(RevealFlusher::class, 'changedFor'))->invoke(null, $entry);
	}//end changedOf()

	/**
	 * A property reveal names the property.
	 *
	 * @return void
	 */
	public function testAPropertyRevealNamesTheProperty(): void {
		self::assertSame(['property' => 'bsn'], $this->changedOf(['property' => 'bsn']));
		self::assertSame(['property' => ''], $this->changedOf([]));
	}//end testAPropertyRevealNamesTheProperty()

	/**
	 * A process entry carries the run and the revealed count instead of the property, in that order.
	 *
	 * @return void
	 */
	public function testAProcessEntryCarriesTheRunInsteadOfTheProperty(): void {
		$changed = $this->changedOf(['property' => 'bsn', 'process' => 'export', 'run' => 'r-1', 'revealed' => '4']);

		self::assertSame(['process' => 'export', 'run' => 'r-1', 'revealed' => 4], $changed);
		self::assertSame(['process', 'run', 'revealed'], array_keys($changed));
	}//end testAProcessEntryCarriesTheRunInsteadOfTheProperty()

	/**
	 * An identifier match adds who asked and whether it matched, never the number itself.
	 *
	 * @return void
	 */
	public function testAnIdentifierMatchAddsWhoAskedAndWhetherItMatched(): void {
		self::assertSame(
			['property' => 'bsn', 'identifierMatch' => 'bsn', 'callingApp' => 'portaliq', 'matched' => 1],
			$this->changedOf(['property' => 'bsn', 'match' => ['identifier' => 'bsn', 'callingApp' => 'portaliq', 'matched' => 1, 'value' => '123456782']])
		);
		self::assertSame(
			['property' => 'x', 'identifierMatch' => '', 'callingApp' => '', 'matched' => 0],
			$this->changedOf(['property' => 'x', 'match' => []])
		);
	}//end testAnIdentifierMatchAddsWhoAskedAndWhetherItMatched()
}//end class
