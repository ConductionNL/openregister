<?php

/**
 * Unit tests for RenameReferenceWarnings over a schema listing that holds a row that is no schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\FlowNamingDocumentsInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewNamingDocumentsInterface;
use OCA\OpenRegister\Service\Schema\RenameReferenceWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A row that is no schema is skipped; the schemas after it are still read.
 */
#[CoversClass(RenameReferenceWarnings::class)]
#[UsesClass(Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schema\NameAtPath::class)]
final class RenameReferenceWarningsNonSchemaRowTest extends TestCase {

	public function testARowThatIsNoSchemaIsSkippedAndTheRestStillWarn(): void {
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('meldingen');
		$schema->setConfiguration(['x-openregister-notifications' => [['event' => 'created', 'link' => '/apps/x/melding/{uuid}']]]);

		$flows = $this->createMock(FlowNamingDocumentsInterface::class);
		$flows->method('namingDocuments')->willReturn([]);
		$views = $this->createMock(ViewNamingDocumentsInterface::class);
		$views->method('namingDocuments')->willReturn([]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([['x-openregister-notifications' => [['link' => 'melding']]], $schema]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$warnings = (new RenameReferenceWarnings(flows: $flows, views: $views, schemas: $schemas, logger: $logger))
			->forPlan(plan: [['op' => 'renameSchema', 'from' => 'melding', 'to' => 'signaal']]);

		$this->assertSame([4], array_column($warnings, 'id'));
		$this->assertSame(['$.0.link'], $warnings[0]['paths']);
	}//end testARowThatIsNoSchemaIsSkippedAndTheRestStillWarn()
}//end class
