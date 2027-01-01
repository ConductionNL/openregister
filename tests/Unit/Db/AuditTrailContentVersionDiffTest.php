<?php

/**
 * An update's audit entry carries the old and new value of what changed, and nothing else.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The diff an update stores, read off the entry the mapper builds.
 */
final class AuditTrailContentVersionDiffTest extends TestCase {

	/**
	 * A mapper whose optional collaborators are all absent.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not registered'));

		return new AuditTrailMapper(
			$this->createMock(IDBConnection::class),
			new AuditTrailMapperServices(
				$container,
				$this->createMock(LoggerInterface::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IRequest::class)
			)
		);
	}//end mapper()

	/**
	 * One state of melding-1.
	 *
	 * @param array<string, mixed> $data    The object's data.
	 * @param string               $version The object's version.
	 *
	 * @return ObjectEntity
	 */
	private function melding(array $data, string $version): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('melding-1');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setVersion($version);
		$object->setObject($data);

		return $object;
	}//end melding()

	/**
	 * A title change stores the title's old and new value; the unchanged status is absent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#scenario-audit-trail-stores-full-diff-for-published-versions
	 */
	public function testAnUpdateStoresOnlyWhatChangedWithBothValues(): void {
		$entry = $this->mapper()->buildEntry(
			change: new AuditedChange(
				old: $this->melding(['title' => 'Overlast', 'status' => 'nieuw'], '1.0.3'),
				new: $this->melding(['title' => 'Geluidsoverlast', 'status' => 'nieuw'], '1.0.4')
			)
		);

		$changed = (array)$entry->getChanged();
		$this->assertSame('update', $entry->getAction());
		$this->assertSame(['old' => 'Overlast', 'new' => 'Geluidsoverlast'], $changed['title']);
		$this->assertArrayNotHasKey('status', $changed, 'an unchanged field is not in the diff');
		$this->assertSame('1.0.4', $entry->getVersion(), 'the entry names the version the update produced');
	}//end testAnUpdateStoresOnlyWhatChangedWithBothValues()

	/**
	 * A status change stores the status's old and new value on the new version.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#scenario-version-increment-on-update
	 */
	public function testAStatusChangeRecordsBothValuesOnTheNewVersion(): void {
		$entry = $this->mapper()->buildEntry(
			change: new AuditedChange(
				old: $this->melding(['status' => 'nieuw'], '1.0.3'),
				new: $this->melding(['status' => 'in_behandeling'], '1.0.4')
			)
		);

		$this->assertSame(['old' => 'nieuw', 'new' => 'in_behandeling'], ((array)$entry->getChanged())['status']);
		$this->assertSame('1.0.4', $entry->getVersion());
	}//end testAStatusChangeRecordsBothValuesOnTheNewVersion()
}//end class
