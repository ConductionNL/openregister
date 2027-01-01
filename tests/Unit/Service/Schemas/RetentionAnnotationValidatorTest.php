<?php

/**
 * RetentionAnnotationValidator: inheritAppraisalFrom must name reference properties.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionDeclarationCheckInterface;
use OCA\OpenRegister\Service\Archival\InheritedAppraisal;
use OCA\OpenRegister\Service\Schemas\RetentionAnnotationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\RetentionAnnotationValidator::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
class RetentionAnnotationValidatorTest extends TestCase {

	private const PROPERTIES = [
		'title'    => ['type' => 'string'],
		'subjects' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/subject']],
		'parent'   => ['type' => 'string', '$ref' => 'subject'],
	];

	private function errors(mixed $annotation): array {
		return (new RetentionAnnotationValidator())->validate($annotation, self::PROPERTIES);
	}

	public function testItChecksTheKeyTheArchivalReaderFollows(): void {
		$this->assertSame('inheritAppraisalFrom', RetentionAnnotationValidator::KEY);
		$this->assertSame(InheritedAppraisal::KEY, RetentionAnnotationValidator::KEY);
	}

	public function testReferencePropertiesAreAccepted(): void {
		$this->assertSame([], $this->errors(['inheritAppraisalFrom' => ['subjects', 'parent']]));
		$this->assertSame([], $this->errors([]));
		$this->assertSame([], $this->errors(null));
	}

	public function testAnInheritFromANonReferenceIsRefused(): void {
		$this->assertSame(
			["inheritAppraisalFrom names 'title', which does not reference other objects."],
			$this->errors(['inheritAppraisalFrom' => ['title']])
		);
	}

	public function testAnUnknownPropertyIsRefused(): void {
		$this->assertSame(
			["inheritAppraisalFrom names 'topics', which is not a property of this schema."],
			$this->errors(['inheritAppraisalFrom' => ['subjects', 'topics']])
		);
	}

	public function testABadShapeIsRefused(): void {
		$this->assertSame(['The annotation must be an object.'], $this->errors('subjects'));
		$this->assertSame(['The annotation must be an object.'], $this->errors(['subjects']));
		$this->assertSame(['inheritAppraisalFrom must be a list of property names.'], $this->errors(['inheritAppraisalFrom' => 'subjects']));
		$this->assertSame(['inheritAppraisalFrom must name properties by their non-empty name.'], $this->errors(['inheritAppraisalFrom' => [3]]));
	}

	public function testTheSchemaSaveRefusesABadDeclaration(): void {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$schema->setConfiguration(['x-openregister-retention' => ['inheritAppraisalFrom' => ['title']]]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage("x-openregister-retention: inheritAppraisalFrom names 'title', which does not reference other objects.");

		(new ArchivalDeclarationRefusals(logger: new NullLogger(), retention: new RetentionAnnotationValidator()))->checkRetention($schema);
	}

	public function testTheSchemaSaveAcceptsASoundOrAbsentDeclaration(): void {
		$refusals = new ArchivalDeclarationRefusals(logger: new NullLogger(), retention: new RetentionAnnotationValidator());
		$schema   = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$refusals->checkRetention($schema);

		$schema->setConfiguration(['x-openregister-retention' => ['inheritAppraisalFrom' => ['subjects']]]);
		$refusals->checkRetention($schema);

		$this->assertSame(['inheritAppraisalFrom' => ['subjects']], $schema->getConfiguration()['x-openregister-retention']);
	}

	public function testTheValidatorAnswersTheKernelPort(): void {
		$this->assertInstanceOf(RetentionDeclarationCheckInterface::class, new RetentionAnnotationValidator());
	}

	public function testTheSchemaSaveAsksThePortAndRefusesWhatItAnswers(): void {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);
		$schema->setConfiguration(['x-openregister-retention' => ['inheritAppraisalFrom' => ['subjects']]]);

		$port = $this->createMock(RetentionDeclarationCheckInterface::class);
		$port->expects($this->once())
			->method('validate')
			->with(['inheritAppraisalFrom' => ['subjects']], self::PROPERTIES)
			->willReturn(['refused by the port']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('refused by the port');

		(new ArchivalDeclarationRefusals(logger: new NullLogger(), retention: $port))->checkRetention($schema);
	}
}
