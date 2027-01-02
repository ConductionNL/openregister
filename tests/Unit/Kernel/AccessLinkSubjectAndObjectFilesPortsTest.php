<?php

/**
 * The access-link subject and object-files ports live in lib/Kernel/Contracts/Core/, so Files names no Core interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkSubjectInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use PHPUnit\Framework\TestCase;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Core binds and implements both ports; the Files callers type against them.
 */
final class AccessLinkSubjectAndObjectFilesPortsTest extends TestCase {

	public function testCoreBindsTheSubjectPortToItsParser(): void {
		$this->assertSame(AccessLinkSubject::class, CoreServiceBindings::bindings()[AccessLinkSubjectInterface::class]);
		$this->assertTrue(is_subclass_of(AccessLinkSubject::class, AccessLinkSubjectInterface::class));
	}

	public function testTheAccessLinkReaderSourcesTypeAgainstTheSubjectPort(): void {
		$type = (new ReflectionProperty(AccessLinkReaderSources::class, 'subjects'))->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(AccessLinkSubjectInterface::class, $type->getName());
	}

	public function testTheFileServiceContractExtendsTheObjectFilesPort(): void {
		$this->assertTrue(is_subclass_of(ObjectFilesInterface::class, StoredFileReaderInterface::class));
		$this->assertTrue(is_subclass_of(ObjectFilesInterface::class, StoredFileWriterInterface::class));
		$this->assertTrue(is_subclass_of(FileServiceInterface::class, ObjectFilesInterface::class));
		$this->assertTrue(is_subclass_of(FileService::class, ObjectFilesInterface::class));
	}
}//end class
