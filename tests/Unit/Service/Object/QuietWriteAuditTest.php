<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and ReflectionMethod::invoke use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectArchivalMetadataInterface;
use OCA\OpenRegister\Service\Object\BulkSaveReporting;
use OCA\OpenRegister\Service\Object\QuietWriteScope;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\SettingsServiceInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * A quiet write is still audited: the save path's audit decision does not depend on the quiet write scope.
 *
 * The audit trail row is written by the save path itself (SaveObject, SaveObjects),
 * not by a listener on the object events, so a quiet event cannot skip it. These
 * tests pin the other half: the save path's decision to write the row is the same
 * inside an open QuietWriteScope as outside it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
final class QuietWriteAuditTest extends TestCase {
	/**
	 * Spec scenario: a declared flow writes quietly and is still audited (single save).
	 *
	 * @return void
	 */
	public function testASaveInsideAQuietScopeStillWritesItsAuditRow(): void {
		$handler  = (new ReflectionClass(SaveObject::class))->newInstanceWithoutConstructor();
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => true]);
		(new ReflectionClass(SaveObject::class))->getProperty('records')->setValue(
			$handler,
			new SaveObjectRecords(
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				settingsService: $settings,
				tmloService: $this->createMock(ObjectArchivalMetadataInterface::class)
			)
		);
		$writesAudit = (new ReflectionClass(SaveObject::class))->getMethod('writesAuditRow');

		$quiet = (new QuietWriteScope())->run(
			work: static fn (): array => [$writesAudit->invoke($handler, false), $writesAudit->invoke($handler, true)]
		);

		$this->assertSame([true, false], $quiet);
		$this->assertSame([true, false], [$writesAudit->invoke($handler, false), $writesAudit->invoke($handler, true)]);
	}//end testASaveInsideAQuietScopeStillWritesItsAuditRow()

	/**
	 * Spec scenario: a declared flow writes quietly and is still audited (bulk chunk).
	 *
	 * @return void
	 */
	public function testABulkChunkInsideAQuietScopeStillWritesItsAuditRows(): void {
		$handler = (new ReflectionClass(SaveObjects::class))->newInstanceWithoutConstructor();
		(new ReflectionClass(SaveObjects::class))->getProperty('reporting')->setValue(
			$handler,
			new BulkSaveReporting(
				logger: $this->createMock(LoggerInterface::class),
				auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
				db: $this->createMock(IDBConnection::class)
			)
		);
		$writesAudit = (new ReflectionClass(SaveObjects::class))->getMethod('writesChunkAudit');

		$this->assertTrue((new QuietWriteScope())->run(work: static fn (): bool => $writesAudit->invoke($handler, true)));
	}//end testABulkChunkInsideAQuietScopeStillWritesItsAuditRows()
}//end class
