<?php

/**
 * Unit test for BpmnSchemaValidator's scoped entity loader: a schema reference
 * the loader cannot serve fails the validation instead of reaching anything
 * else, and a missing schema directory resolves nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use DOMDocument;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator::class)]
class BpmnSchemaValidatorLoaderEdgeTest extends TestCase {

	/**
	 * A minimal document that validates against the vendored set.
	 *
	 * @return DOMDocument The document.
	 */
	private function validDocument(): DOMDocument {
		$document = new DOMDocument();
		$document->loadXML(
			'<?xml version="1.0" encoding="UTF-8"?>'
			. '<bpmn:definitions xmlns:bpmn="http://www.omg.org/spec/BPMN/20100524/MODEL"'
			. ' id="Definitions_1" targetNamespace="urn:openregister:test">'
			. '<bpmn:process id="Process_1" isExecutable="false"><bpmn:startEvent id="s1"/></bpmn:process>'
			. '</bpmn:definitions>'
		);

		return $document;
	}//end validDocument()

	/**
	 * Run a validation, counting the PHP warnings it raises instead of letting them through.
	 *
	 * A schema set that cannot be loaded makes `schemaValidate()` warn "Invalid Schema" on top of the
	 * libxml errors it records, so the refusing loaders below are run through this.
	 *
	 * @param BpmnSchemaValidator $validator The validator.
	 *
	 * @return array{0: array{message: string, line: int, element: string}|null, 1: int} The violation and the warning count.
	 */
	private function quietly(BpmnSchemaValidator $validator): array {
		$warnings = 0;
		set_error_handler(static function () use (&$warnings): bool {
			$warnings++;
			return true;
		});
		try {
			$violation = $validator->firstViolation(document: $this->validDocument());
		} finally {
			restore_error_handler();
		}

		return [$violation, $warnings];
	}//end quietly()

	/**
	 * The fixture validates with the real loader, so a failure below is the loader's.
	 *
	 * @return void
	 */
	public function testTheFixtureValidatesWithTheVendoredSet(): void {
		$this->assertNull((new BpmnSchemaValidator())->firstViolation(document: $this->validDocument()));
	}//end testTheFixtureValidatesWithTheVendoredSet()

	/**
	 * A schema directory that does not exist resolves no reference, not even the root's name.
	 *
	 * @return void
	 */
	public function testAMissingSchemaDirectoryResolvesNothing(): void {
		$validator = new class extends BpmnSchemaValidator {
			public function schemaDirectory(): string {
				return sys_get_temp_dir() . '/no-such-bpmn-schema-dir-' . bin2hex(random_bytes(4));
			}
		};

		$this->assertNull($validator->resolveSchemaReference(systemId: 'BPMN20.xsd'));
		$this->assertNull($validator->resolveSchemaReference(systemId: 'Semantic.xsd'));
	}//end testAMissingSchemaDirectoryResolvesNothing()

	/**
	 * When the loader can serve no reference, a valid document fails instead of reaching another file.
	 *
	 * @return void
	 */
	public function testAReferenceTheLoaderRefusesFailsTheValidation(): void {
		$validator = new class extends BpmnSchemaValidator {
			public array $asked = [];

			public function resolveSchemaReference(string $systemId): ?string {
				$this->asked[] = $systemId;
				return null;
			}
		};

		[$violation, $warnings] = $this->quietly(validator: $validator);

		$this->assertNotNull($violation);
		$this->assertNotSame('', $violation['message']);
		$this->assertGreaterThan(0, $warnings, 'an unloadable schema set warns');
		$this->assertNotSame([], $validator->asked);
	}//end testAReferenceTheLoaderRefusesFailsTheValidation()

	/**
	 * A resolved path that cannot be opened fails the validation as well.
	 *
	 * @return void
	 */
	public function testAResolvedPathThatCannotBeOpenedFailsTheValidation(): void {
		$validator = new class extends BpmnSchemaValidator {
			public int $asked = 0;

			public function resolveSchemaReference(string $systemId): ?string {
				$this->asked++;
				return sys_get_temp_dir() . '/no-such-bpmn-schema-' . bin2hex(random_bytes(4)) . '.xsd';
			}
		};

		[$violation, $warnings] = $this->quietly(validator: $validator);

		$this->assertNotNull($violation);
		$this->assertGreaterThan(0, $validator->asked);
		$this->assertGreaterThan(0, $warnings, 'fopen() on the missing path warns');
	}//end testAResolvedPathThatCannotBeOpenedFailsTheValidation()

	/**
	 * The loader is put back after validation: a later validation with the real class still passes.
	 *
	 * @return void
	 */
	public function testTheLoaderIsRestoredAfterARefusedReference(): void {
		$refusing = new class extends BpmnSchemaValidator {
			public function resolveSchemaReference(string $systemId): ?string {
				return null;
			}
		};
		$this->assertNotNull($this->quietly(validator: $refusing)[0]);

		$this->assertNull((new BpmnSchemaValidator())->firstViolation(document: $this->validDocument()));
	}//end testTheLoaderIsRestoredAfterARefusedReference()

	/**
	 * A failed validation for which libxml recorded nothing still names a violation, without a line or element.
	 *
	 * Reached through reflection: libxml always records an error when schemaValidate() fails, so the
	 * empty list is the defensive answer the method gives, not a state a document can produce.
	 *
	 * @return void
	 */
	public function testAFailureWithoutRecordedErrorsStillNamesAViolation(): void {
		$method = new ReflectionMethod(BpmnSchemaValidator::class, 'violationFrom');

		$violation = $method->invoke(new BpmnSchemaValidator(), []);

		$this->assertSame(
			[
				'message' => 'The document does not validate against the BPMN 2.0 schema.',
				'line'    => 0,
				'element' => '',
			],
			$violation
		);
	}//end testAFailureWithoutRecordedErrorsStillNamesAViolation()
}//end class
