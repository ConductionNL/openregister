<?php

/**
 * Direct tests for BaseSchemaProposer::danglingLinks(): links to rows the export does not hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseSchemaProposer;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseSchemaProposer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(BaseColumnLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
final class BaseSchemaProposerDanglingLinksTest extends TestCase {

	/**
	 * Every linked id the target table does not hold is one outcome, in table, row and link order; plain
	 * columns and present links are not.
	 *
	 * @return void
	 */
	public function testEachMissingLinkIsOneOutcome(): void {
		$klanten   = new BaseTable('klanten', [new BaseColumn('Naam', BaseColumn::TYPE_STRING)], ['1' => ['Naam' => 'Jansen'], '2' => ['Naam' => 'Vries']]);
		$contacten = new BaseTable(
			'contacten',
			[new BaseColumn('Naam', BaseColumn::TYPE_STRING), new BaseColumn('Klant', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten'))],
			[
				'c1' => ['Naam' => 'Piet', 'Klant' => [1, 7]],
				'c2' => ['Naam' => 'Kees', 'Klant' => 8],
				'c3' => ['Naam' => 'Anna'],
			]
		);

		$outcomes = (new BaseSchemaProposer())->danglingLinks(new BaseSet('crm', 'airtable', [$klanten, $contacten]));

		$this->assertSame(
			[
				[
					'table'   => 'contacten',
					'row'     => 'c1',
					'column'  => 'Klant',
					'missing' => '7',
					'message' => 'Row c1 of "contacten" links through "Klant" to row 7 of "klanten", which is not in the export; '
						. 'it is imported without that link.',
				],
				[
					'table'   => 'contacten',
					'row'     => 'c2',
					'column'  => 'Klant',
					'missing' => '8',
					'message' => 'Row c2 of "contacten" links through "Klant" to row 8 of "klanten", which is not in the export; '
						. 'it is imported without that link.',
				],
			],
			$outcomes
		);
	}

	/**
	 * A base whose links all resolve, or that has no links, has no dangling links.
	 *
	 * @return void
	 */
	public function testResolvedLinksAreNotDangling(): void {
		$klanten = new BaseTable('klanten', [new BaseColumn('Ouder', BaseColumn::TYPE_LINK, new BaseColumnLink('klanten', false))], ['1' => ['Ouder' => ['2']], '2' => []]);

		$this->assertSame([], (new BaseSchemaProposer())->danglingLinks(new BaseSet('crm', 'airtable', [$klanten])));
	}
}
