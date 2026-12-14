<?php

/**
 * BaseImportViews: a base's record views become saved views (REQ-WBB-001, task 3.1).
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\PrivateViewCreator;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\Import\BaseImportViews;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(BaseImportViews::class)]
#[CoversClass(PrivateViewCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
final class BaseImportViewsTest extends TestCase {

	public function testEachRecordViewIsSavedPrivatelyOverItsTablesNewType(): void {
		$edits = [];
		$views = $this->createMock(ViewService::class);
		$views->method('create')->willReturnCallback(
			static function (ViewEdit $edit) use (&$edits): View {
				$edits[] = $edit;
				if ($edit->definition->name === 'Kapot') {
					throw new RuntimeException('refused');
				}

				$view = new View();
				$view->setId(40 + count($edits));
				return $view;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$set = new BaseSet(
			name: 'Projectbeheer',
			source: 'baserow',
			tables: [
				'Projecten' => new BaseTable(name: 'Projecten', columns: [], rows: []),
				'Taken'     => new BaseTable(name: 'Taken', columns: [], rows: [], views: ['Alle taken', 'Per status', 'Kapot']),
				'Los'       => new BaseTable(name: 'Los', columns: [], rows: [], views: ['Niet geimporteerd']),
			]
		);

		$result = (new BaseImportViews(views: new PrivateViewCreator(views: $views), logger: $logger))->save(
			set: $set,
			registerId: 3,
			schemaIds: ['Projecten' => 10, 'Taken' => 11],
			owner: 'beheer'
		);

		$this->assertSame(['saved' => 2, 'failed' => 1, 'ids' => [41, 42]], $result);
		$this->assertSame(['Alle taken', 'Per status', 'Kapot'], array_map(static fn (ViewEdit $e): string => $e->definition->name, $edits));
		$this->assertSame([3], $edits[0]->definition->query['registers']);
		$this->assertSame([11], $edits[0]->definition->query['schemas']);
		$this->assertNull($edits[0]->definition->presentation);
		$this->assertSame('beheer', $edits[0]->audience->owner);
		$this->assertFalse($edits[0]->audience->isPublic);
		$this->assertFalse($edits[0]->audience->isDefault);
	}
}
