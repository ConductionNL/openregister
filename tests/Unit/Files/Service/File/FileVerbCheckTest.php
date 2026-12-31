<?php

/**
 * Tests that FileVerbCheck sees file verbs named in an authorization block, a declared block or its matrix.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\File\FileVerbCheck;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use PHPUnit\Framework\TestCase;

/**
 * FileVerbCheck::namedIn over plain blocks and permission matrices.
 */
final class FileVerbCheckTest extends TestCase {
	private function check(): FileVerbCheck {
		return new FileVerbCheck(
			schema: $this->createMock(Schema::class),
			object: $this->createMock(ObjectEntity::class),
			verb: ObjectFileAccess::READ_FILES
		);
	}

	public function testItKeepsWhatItIsGiven(): void {
		$schema = $this->createMock(Schema::class);
		$object = $this->createMock(ObjectEntity::class);
		$check  = new FileVerbCheck(schema: $schema, object: $object, verb: ObjectFileAccess::ADD_FILES);

		self::assertSame($schema, $check->schema);
		self::assertSame($object, $check->object);
		self::assertSame(ObjectFileAccess::ADD_FILES, $check->verb);
	}

	public function testAFileVerbInTheAuthorizationBlockCounts(): void {
		self::assertTrue($this->check()->namedIn([ObjectFileAccess::DELETE_FILES => ['admin']], null));
	}

	public function testAFileVerbInTheDeclaredBlockCounts(): void {
		self::assertTrue($this->check()->namedIn(['read' => ['public']], [ObjectFileAccess::ADD_FILES => ['editors']]));
	}

	public function testBlocksWithoutFileVerbsDoNotCount(): void {
		self::assertFalse($this->check()->namedIn(['read' => ['public'], 'update' => ['editors']], ['create' => ['editors']]));
		self::assertFalse($this->check()->namedIn(null, 'not a block'));
	}

	public function testAMatrixRowWithAFileVerbCounts(): void {
		$declared = [ObjectAccessInterface::MATRIX_KEY => ['rows' => [
			['actions' => ['read']],
			['actions' => [ObjectFileAccess::READ_FILES]],
		]]];

		self::assertTrue($this->check()->namedIn(null, $declared));
	}

	public function testMatrixRowsWithoutFileVerbsDoNotCount(): void {
		$declared = [ObjectAccessInterface::MATRIX_KEY => ['rows' => [['actions' => ['read', 'update']], 'not a row', ['actions' => 'read']]]];

		self::assertFalse($this->check()->namedIn(null, $declared));
		self::assertFalse($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => ['rows' => 'none']]));
		self::assertFalse($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => 'none']));
	}

	public function testAMatrixThatDeclaresFileVerbsCounts(): void {
		self::assertTrue($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => [ObjectFileAccess::MATRIX_FILE_VERBS => true, 'rows' => []]]));
	}

	public function testAMatrixThatSwitchesFileVerbsOffFallsBackToItsRows(): void {
		$off = [ObjectFileAccess::MATRIX_FILE_VERBS => false];

		self::assertFalse($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => $off + ['rows' => [['actions' => ['read']]]]]));
		self::assertTrue($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => $off + ['rows' => [['actions' => [ObjectFileAccess::ADD_FILES]]]]]));
	}

	public function testAMatrixWithRowsFromAnotherSourceCounts(): void {
		self::assertTrue($this->check()->namedIn(null, [ObjectAccessInterface::MATRIX_KEY => [ObjectAccessInterface::MATRIX_ROWS_FROM_KEY => 'roles']]));
	}
}
