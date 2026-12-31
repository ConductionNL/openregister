<?php

/**
 * Tests for the record a delete reached, as the archival retention guard sees it.
 *
 * Pins that the candidate carries its uuid, schema, register and operation, and
 * that the schema label is the identifier as carried (string or integer) or
 * `unknown` when the record carries none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DeletionCandidate;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DeletionCandidate.
 */
class DeletionCandidateTest extends TestCase {

	public function testTheCandidateCarriesWhatItWasBuiltWith(): void {
		$candidate = new DeletionCandidate('uuid-1', 'case', 7, 'delete');

		$this->assertSame('uuid-1', $candidate->uuid);
		$this->assertSame('case', $candidate->schema);
		$this->assertSame(7, $candidate->register);
		$this->assertSame('delete', $candidate->operation);
	}

	public function testTheSchemaLabelIsTheIdentifierAsCarried(): void {
		$this->assertSame('case', (new DeletionCandidate('u', 'case', null, 'delete'))->schemaAsCarried());
		$this->assertSame('42', (new DeletionCandidate('u', 42, null, 'delete'))->schemaAsCarried());
		$this->assertSame('0', (new DeletionCandidate('u', 0, null, 'delete'))->schemaAsCarried());
	}

	public function testTheSchemaLabelIsUnknownWhenTheRecordCarriesNone(): void {
		$this->assertSame('unknown', (new DeletionCandidate('u', null, null, 'delete'))->schemaAsCarried());
	}
}
