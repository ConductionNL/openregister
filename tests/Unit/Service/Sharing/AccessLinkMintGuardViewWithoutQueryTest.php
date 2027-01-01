<?php

/**
 * AccessLinkMintGuard: a view that stores no query at all.
 *
 * A view whose query column reads back as null names no register and no
 * schema, so once the view itself reaches the caller there is nothing further
 * to check: it may be published, and no register or schema is looked up.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkViewReaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkViewReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
class AccessLinkMintGuardViewWithoutQueryTest extends TestCase {

	public function testAViewWithNoStoredQueryIsPublishableWithoutLookingUpARegisterOrSchema(): void {
		$view = new View();
		$view->setQuery(null);

		$views = $this->createMock(ViewMapper::class);
		$views->expects($this->once())->method('find')->with('view-uuid', true, true)->willReturn($view);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->never())->method('find');
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->never())->method('find');

		$guard = new AccessLinkMintGuard(
			objects: $this->createMock(ObjectService::class),
			viewReaders: new AccessLinkViewReaders(
				views: $views,
				catalog: new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $this->createMock(MagicMapperInterface::class))
			),
		);

		$this->assertTrue($guard->mayMint(subjectType: AccessLink::SUBJECT_VIEW, subjectId: ' view-uuid '));
	}
}
