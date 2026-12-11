<?php

/**
 * A whole part reset to a value that is no list or map is written as empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ShippedBaseline\LeafReset;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaPartWriter;
use OCA\OpenRegister\Service\ShippedBaseline\GuardedAnnotations;
use OCA\OpenRegister\Service\ShippedBaseline\LiveDescriptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaPartWriter::class)]
#[UsesClass(LiveDescriptor::class)]
#[UsesClass(LeafReset::class)]
#[UsesClass(GuardedAnnotations::class)]
#[UsesClass(Schema::class)]
final class SchemaPartWriterScalarPartTest extends TestCase {

	public function testAScalarWholePartIsWrittenEmpty(): void {
		$schema = new Schema();
		$schema->setRequired(['level']);

		(new SchemaPartWriter())->write(schema: $schema, leaf: new LeafReset(segments: ['required'], to: 'level'));

		$this->assertSame([], $schema->getRequired());
	}//end testAScalarWholePartIsWrittenEmpty()
}//end class
