<?php

/**
 * Unit tests for InstanceSetObjectReaders: the optional object readers an instance set applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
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

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface;
use OCA\OpenRegister\Service\Import\InstanceFileCollector;
use OCA\OpenRegister\Service\Import\InstanceSetObjectReaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InstanceSetObjectReaders::class)]
final class InstanceSetObjectReadersTest extends TestCase {

	/**
	 * Without readers the set reads no files and opens no field-encrypted values.
	 *
	 * @return void
	 */
	public function testWithoutReadersBothAreAbsent(): void {
		$readers = new InstanceSetObjectReaders();

		$this->assertNull($readers->files);
		$this->assertNull($readers->fields);
	}

	/**
	 * Each reader is kept as given, and one may come without the other.
	 *
	 * @return void
	 */
	public function testKeepsEachReaderAsGiven(): void {
		$files  = $this->createMock(InstanceFileCollector::class);
		$fields = $this->createMock(FieldEnvelopeOpenerInterface::class);

		$both = new InstanceSetObjectReaders(files: $files, fields: $fields);
		$this->assertSame($files, $both->files);
		$this->assertSame($fields, $both->fields);

		$onlyFields = new InstanceSetObjectReaders(fields: $fields);
		$this->assertNull($onlyFields->files);
		$this->assertSame($fields, $onlyFields->fields);
	}
}
