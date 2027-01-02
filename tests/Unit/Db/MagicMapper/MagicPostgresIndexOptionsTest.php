<?php

/**
 * Unit tests for MagicPostgresIndexOptions and how MagicPostgresIndexes reads it.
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

use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexOptions;
use OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * The optional settings default to none and reach the index creator unchanged.
 */
class MagicPostgresIndexOptionsTest extends TestCase {

	/**
	 * Without arguments there is no probe and no text search configuration.
	 *
	 * @return void
	 */
	public function testDefaultsAreNone(): void {
		$options = new MagicPostgresIndexOptions();

		$this->assertNull($options->unaccent);
		$this->assertNull($options->textSearchConfig);
	}//end testDefaultsAreNone()

	/**
	 * The index creator keeps the probe and the configuration it was given.
	 *
	 * @return void
	 */
	public function testTheIndexCreatorKeepsWhatItWasGiven(): void {
		$db       = $this->createMock(IDBConnection::class);
		$unaccent = new MagicUnaccentProbe(db: $db, logger: new NullLogger());
		$indexes  = new MagicPostgresIndexes(
			db: $db,
			logger: new NullLogger(),
			trgm: new MagicPgTrgmProbe(db: $db, logger: new NullLogger()),
			options: new MagicPostgresIndexOptions(unaccent: $unaccent, textSearchConfig: 'dutch')
		);

		$this->assertSame($unaccent, (new ReflectionProperty(MagicPostgresIndexes::class, 'unaccent'))->getValue($indexes));
		$this->assertSame('dutch', (new ReflectionProperty(MagicPostgresIndexes::class, 'textSearchConfig'))->getValue($indexes));
	}//end testTheIndexCreatorKeepsWhatItWasGiven()
}//end class
