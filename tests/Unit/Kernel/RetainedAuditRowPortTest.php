<?php

/**
 * The retained audit-row port: the file audit and the entity-relation decision audit write through it.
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

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\FilesMapperRegistrar;
use OCA\OpenRegister\Db\ServiceAliases;
use OCA\OpenRegister\Files\Service\File\FileAuditHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * File storage asks the port; the shared audit trail mapper answers.
 */
final class RetainedAuditRowPortTest extends TestCase {

	public function testThePortResolvesToTheSharedAuditTrailMapper(): void {
		$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[RetainedAuditRowInterface::class]);
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, RetainedAuditRowInterface::class));
		$this->assertTrue(is_subclass_of(AuditTrailMapper::class, RetainedAuditRowInterface::class));
	}

	public function testTheFileAuditAndTheRelationDecisionAuditTypeAgainstThePort(): void {
		foreach ([FileAuditHandler::class, EntityRelationDecisionNotices::class] as $class) {
			$type = (new ReflectionProperty($class, 'auditTrailMapper'))->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$this->assertSame(RetainedAuditRowInterface::class, $type->getName(), $class . '::$auditTrailMapper');
		}
	}

	public function testTheFilesRegistrarNamesNoCoreRegistrarOrCoreMapperInterface(): void {
		$source = (string)file_get_contents((string)(new ReflectionClass(FilesMapperRegistrar::class))->getFileName());

		$this->assertStringNotContainsString('DbRegistrar::', $source);
		$this->assertStringNotContainsString('AuditTrailMapperInterface', $source);
		$this->assertStringContainsString('(new DirectServiceAliases())->aliasAll(', $source);
	}

	public function testServiceAliasesAliasesEveryEntryOfTheMap(): void {
		$context = new RecordingRegistrationContext();
		ServiceAliases::bind(context: $context, bindings: ['A' => 'B', 'C' => 'D']);

		$this->assertSame(['A' => 'B', 'C' => 'D'], array_column($context->aliases, 'target', 'alias'));
	}
}//end class
