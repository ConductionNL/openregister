<?php

/**
 * Unit test for RelationGraphDownload.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RelationGraphDownload;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The relation graph as a CSV download.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RelationGraphDownload::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class RelationGraphDownloadTest extends TestCase {
	public function testTheDownloadIsNamedAfterTheObjectAndIsCsv(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$download = (new RelationGraphDownload())->of(object: $object, rows: [['a', 'b']]);

		$this->assertStringContainsString('relation-graph-obj-1.csv', $download->getHeaders()['Content-Disposition']);
		$this->assertSame('text/csv', $download->getHeaders()['Content-Type']);
	}

	public function testEveryRowIsOneCsvLine(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-2');

		$download = (new RelationGraphDownload())->of(object: $object, rows: new \ArrayIterator([['id', 'title'], ['1', 'Hello, world']]));

		$this->assertSame("id,title\n1,\"Hello, world\"\n", $download->render());
	}

	public function testNoRowsIsAnEmptyFile(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-3');

		$this->assertSame('', (new RelationGraphDownload())->of(object: $object, rows: [])->render());
	}
}
