<?php

/**
 * Unit tests for MagicTableHandlerOptions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerOptions;
use PHPUnit\Framework\TestCase;

/**
 * Each collaborator defaults to none and is kept as given.
 */
class MagicTableHandlerOptionsTest extends TestCase {

	/**
	 * Without arguments there is no healer, no catalogue cache and no build lock source.
	 *
	 * @return void
	 */
	public function testDefaultsAreNone(): void {
		$options = new MagicTableHandlerOptions();

		$this->assertNull($options->metadataColumns);
		$this->assertNull($options->catalogue);
		$this->assertNull($options->buildLocks);
	}//end testDefaultsAreNone()

	/**
	 * The build lock source is kept and answers as given.
	 *
	 * @return void
	 */
	public function testKeepsTheBuildLockSource(): void {
		$options = new MagicTableHandlerOptions(buildLocks: static fn (): ?object => null);

		$this->assertNotNull($options->buildLocks);
		$this->assertNull(($options->buildLocks)());
	}//end testKeepsTheBuildLockSource()
}//end class
