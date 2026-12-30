<?php

/**
 * Unit tests for RuleTrialObject.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rules\RuleTrialObject;
use PHPUnit\Framework\TestCase;

class RuleTrialObjectTest extends TestCase {

	public function testItCarriesTheStoredObjectAndItsSchema(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$schema = new Schema();
		$schema->setSlug('meldingen');

		$stored = new RuleTrialObject(object: $object, schema: $schema);

		$this->assertSame($object, $stored->object);
		$this->assertSame($schema, $stored->schema);
		$this->assertSame('u-1', $stored->object->getUuid());
		$this->assertSame('meldingen', $stored->schema->getSlug());
	}
}
