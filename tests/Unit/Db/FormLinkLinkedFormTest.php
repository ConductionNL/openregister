<?php

/**
 * Unit tests for the FormLink entity as the Kernel's LinkedFormInterface.
 *
 * A task resolver reads a form link only through LinkedFormInterface and finds
 * it through LinkedFormLookupInterface. These tests pin that the entity and the
 * mapper still fulfil those contracts, and that the container binds the lookup.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\FormLink;
use OCA\OpenRegister\Db\FormLinkMapper;
use OCA\OpenRegister\Db\FormLinkMapperInterface;
use OCA\OpenRegister\Db\IntegrationsMapperBindings;
use OCA\OpenRegister\Kernel\Contracts\LinkedFormInterface;
use OCA\OpenRegister\Kernel\Contracts\LinkedFormLookupInterface;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
class FormLinkLinkedFormTest extends TestCase {

	public function testTheContractGettersReturnTheCachedSnapshot(): void {
		$expires = new DateTime('2026-12-31T23:59:00+00:00');
		$link = new FormLink();
		$link->setFormHash('hash-42');
		$link->setTitle('Budget intake');
		$link->setStatus('closed');
		$link->setExpiresAt($expires);

		$this->assertInstanceOf(LinkedFormInterface::class, $link);
		$this->assertSame('hash-42', $link->getFormHash());
		$this->assertSame('Budget intake', $link->getTitle());
		$this->assertSame('closed', $link->getStatus());
		$this->assertSame($expires, $link->getExpiresAt());

	}//end testTheContractGettersReturnTheCachedSnapshot()

	public function testAnEmptyLinkReadsAsNulls(): void {
		$link = new FormLink();

		$this->assertNull($link->getFormHash());
		$this->assertNull($link->getTitle());
		$this->assertNull($link->getStatus());
		$this->assertNull($link->getExpiresAt());

	}//end testAnEmptyLinkReadsAsNulls()

	public function testTheSettersStillMarkTheFieldsForUpdate(): void {
		$link = new FormLink();
		$link->setStatus('open');
		$link->setTitle('Intake');

		$updated = $link->getUpdatedFields();
		$this->assertArrayHasKey('status', $updated);
		$this->assertArrayHasKey('title', $updated);
		$this->assertSame('open', $link->jsonSerialize()['status']);

	}//end testTheSettersStillMarkTheFieldsForUpdate()

	public function testTheMapperIsTheLookup(): void {
		$this->assertTrue(is_subclass_of(FormLinkMapperInterface::class, LinkedFormLookupInterface::class));
		$this->assertTrue(is_subclass_of(FormLinkMapper::class, LinkedFormLookupInterface::class));
		$this->assertSame(FormLinkMapper::class, IntegrationsMapperBindings::BINDINGS[LinkedFormLookupInterface::class]);

	}//end testTheMapperIsTheLookup()
}//end class
