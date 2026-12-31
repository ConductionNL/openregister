<?php

/**
 * A schema keeps its Talk participant opt-in through a save and a later read.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/guardian-participant-messaging-leaf/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use PHPUnit\Framework\TestCase;

/**
 * The save-time configuration check drops keys outside the annotation vocabulary; the opt-in must not be one of them.
 */
final class TalkParticipantsOptInTest extends TestCase {

	/**
	 * Scenario "A schema declares the opt-in": the saved key reads back as true, also from the serialised schema.
	 *
	 * @return void
	 */
	public function testASchemaDeclaresTheOptIn(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-talk-participants' => true]);
		(new ConfigurationCheck())->settle(schema: $schema);

		$this->assertNull($schema->uncheckedConfiguration());
		$this->assertTrue($schema->getConfiguration()['x-openregister-talk-participants'] ?? null);

		$read = new Schema();
		$read->hydrate(['configuration' => $schema->jsonSerialize()['configuration']]);

		$this->assertTrue($read->getConfiguration()['x-openregister-talk-participants'] ?? null);
	}//end testASchemaDeclaresTheOptIn()
}//end class
