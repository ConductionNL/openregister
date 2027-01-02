<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\DeletionRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The deletion run hands out the object, its table and the trigger slug of one delete.
 */
#[CoversClass(DeletionRun::class)]
#[UsesClass(DeleteCaller::class)]
class DeletionRunTest extends TestCase {

	public function testItKeepsTheUuidTheCallerAskedFor(): void {
		$run = new DeletionRun(context: ['object' => new ObjectEntity()], uuid: 'abc-123');

		$this->assertSame('abc-123', $run->uuid);
		$this->assertInstanceOf(DeleteCaller::class, $run->caller);
	}

	public function testObjectIsTheOneOfTheContext(): void {
		$object = new ObjectEntity();

		$run = new DeletionRun(context: ['object' => $object], uuid: 'abc-123');

		$this->assertSame($object, $run->object());
	}

	public function testTableCarriesTheRegisterAndSchemaWhenBothAreEntities(): void {
		$register = new Register();
		$schema   = new Schema();
		$run      = new DeletionRun(context: ['object' => new ObjectEntity(), 'register' => $register, 'schema' => $schema], uuid: 'u');

		$table = $run->table();

		$this->assertNotNull($table);
		$this->assertSame($register, $table->register);
		$this->assertSame($schema, $table->schema);
	}

	public function testTableIsNullWhenTheRegisterIsNotAnEntity(): void {
		$run = new DeletionRun(context: ['object' => new ObjectEntity(), 'register' => 12, 'schema' => new Schema()], uuid: 'u');

		$this->assertNull($run->table());
	}

	public function testTableIsNullWhenTheSchemaIsMissing(): void {
		$run = new DeletionRun(context: ['object' => new ObjectEntity(), 'register' => new Register()], uuid: 'u');

		$this->assertNull($run->table());
	}

	public function testTriggerSlugIsTheSlugOfTheSchema(): void {
		$schema = new Schema();
		$schema->setSlug('contracts');
		$run = new DeletionRun(context: ['object' => new ObjectEntity(), 'schema' => $schema], uuid: 'u');

		$this->assertSame('contracts', $run->triggerSlug());
	}

	public function testTriggerSlugIsNullWithoutASchemaEntity(): void {
		$run = new DeletionRun(context: ['object' => new ObjectEntity(), 'schema' => 'contracts'], uuid: 'u');

		$this->assertNull($run->triggerSlug());
	}
}
