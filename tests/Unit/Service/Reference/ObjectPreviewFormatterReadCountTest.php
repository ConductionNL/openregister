<?php

/**
 * Tests that ObjectPreviewFormatter reads a schema and a register once however many links name them
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Reference;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Ten links to objects of one schema cost one schema read and one register read.
 */
#[CoversClass(ObjectPreviewFormatter::class)]
final class ObjectPreviewFormatterReadCountTest extends TestCase {

	/**
	 * The formatter over mappers that must be read once each.
	 *
	 * @return ObjectPreviewFormatter
	 */
	private function formatter(): ObjectPreviewFormatter {
		$schema = new Schema();
		$schema->setTitle('Cases');
		$schema->setIcon('Briefcase');
		$schemas = $this->createMock(type: SchemaMapperInterface::class);
		$schemas->expects(self::once())->method('find')->willReturn($schema);

		$register = new Register();
		$register->setTitle('Dossiers');
		$registers = $this->createMock(type: RegisterMapperInterface::class);
		$registers->expects(self::once())->method('find')->willReturn($register);

		$urls = $this->createStub(type: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example.com/');

		return new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $this->createStub(type: IL10N::class),
			sources: new ObjectPreviewSources(
				container: $this->createStub(type: ContainerInterface::class),
				deepLinkRegistry: $this->createStub(type: AppDeepLinksInterface::class),
				schemaMapper: $schemas,
				registerMapper: $registers,
			),
			logger: $this->createStub(type: LoggerInterface::class),
		);
	}//end formatter()

	/**
	 * Ten lookups of one schema's name and icon read the schema once, and ten of its register read the register once.
	 *
	 * @return void
	 */
	public function testTenLinksCostOneSchemaReadAndOneRegisterRead(): void {
		$formatter = $this->formatter();

		for ($link = 0; $link < 10; $link++) {
			self::assertSame(expected: 'Cases', actual: $formatter->resolveSchemaName(12));
			self::assertSame(expected: 'Briefcase', actual: $formatter->resolveSchemaIconName(12));
			self::assertSame(expected: 'Dossiers', actual: $formatter->resolveRegisterName(4));
		}
	}//end testTenLinksCostOneSchemaReadAndOneRegisterRead()
}//end class
