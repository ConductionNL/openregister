<?php

/**
 * The parts split out of Organisation still behave as the entity's own.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Organisation\OrganisationDefaultAuthorization;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrganisationDefaultAuthorization::class)]
class OrganisationPartsTest extends TestCase {

	/**
	 * A new organisation gets an empty CRUD block per resource and the special rights with their default holders.
	 *
	 * @return void
	 */
	public function testDefaultAuthorization(): void {
		$crud = ['create' => [], 'read' => [], 'update' => [], 'delete' => []];
		$expected = [
			'register' => $crud,
			'schema' => $crud,
			'object' => $crud,
			'view' => $crud,
			'agent' => $crud,
			'configuration' => $crud,
			'application' => $crud,
			'agent_use' => ['*'],
			'llm_use' => ['*'],
			'grant_manage' => [],
		];

		$this->assertSame($expected, OrganisationDefaultAuthorization::rights());
		$this->assertSame($expected, (new Organisation())->getAuthorization());
	}//end testDefaultAuthorization()

	/**
	 * The quota and linked-item columns keep their accessors and their serialised keys.
	 *
	 * @return void
	 */
	public function testQuotaAndLinkedItemFieldsStayEntityFields(): void {
		$organisation = new Organisation();
		$organisation->setStorageQuota(1024);
		$organisation->setObjectQuotaSchema('case');
		$organisation->setDeck(['board' => 7]);

		$this->assertSame(1024, $organisation->getStorageQuota());
		$this->assertSame('case', $organisation->getObjectQuotaSchema());
		$this->assertSame(['board' => 7], $organisation->getDeck());
		$this->assertArrayHasKey('storageQuota', $organisation->getUpdatedFields());
		$this->assertArrayHasKey('deck', $organisation->getUpdatedFields());

		$json = $organisation->jsonSerialize();
		$this->assertSame(['board' => 7], $json['_deck']);
	}//end testQuotaAndLinkedItemFieldsStayEntityFields()
}//end class
