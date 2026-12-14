<?php

/**
 * BpmnSchemaValidator's entity-loader restore on a PHP that cannot read the
 * current loader back (before 8.4): the behaviour is probed instead, and the
 * process is left refusing local files exactly when it refused them before.
 *
 * The runtime here has libxml_get_external_entity_loader(), so the shadowed
 * function_exists() answers that it does not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use DOMDocument;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Bpmn\BpmnSchemaValidator
 * @uses   \OCA\OpenRegister\Tests\Support\FunctionShadow
 */
class BpmnSchemaValidatorPre84LoaderTest extends TestCase {

	/**
	 * The entity loader in force before the test, put back afterwards.
	 *
	 * @var callable|null
	 */
	private $previousEntityLoader = null;

	/**
	 * Answer that the loader cannot be read back, as PHP before 8.4 does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (\function_exists('libxml_get_external_entity_loader') === true) {
			$this->previousEntityLoader = \libxml_get_external_entity_loader();
		}

		FunctionShadow::override(
			'function_exists',
			static fn (array $args, callable $real): bool => $args[0] === 'libxml_get_external_entity_loader' ? false : (bool)$real(...$args)
		);
	}//end setUp()

	/**
	 * Drop the shadow and the loader a test installed.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		// Put back what was in force (Nextcloud's blocking loader on the CI legs), not null.
		libxml_set_external_entity_loader($this->previousEntityLoader);
		parent::tearDown();
	}//end tearDown()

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
	 * Whether a readable local file loads under the loader now installed.
	 *
	 * @param string $path The file.
	 *
	 * @return bool True when it loads.
	 */
	private static function loads(string $path): bool {
		$previous = libxml_use_internal_errors(true);
		$loaded   = (new DOMDocument())->load($path, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $loaded;
	}//end loads()

	/**
	 * A process that loaded local files validates and still loads them afterwards.
	 *
	 * @return void
	 */
	public function testAnOpenProcessIsLeftOpen(): void {
		// An open process: no loader. Under a booted Nextcloud one is already installed.
		libxml_set_external_entity_loader(null);
		$validator = new BpmnSchemaValidator();
		$this->assertTrue(self::loads(path: $validator->rootSchema()), 'precondition: no loader blocks');

		$this->assertNull($validator->firstViolation(document: $this->validDocument()));

		$this->assertTrue(self::loads(path: $validator->rootSchema()), 'the default loader is back');
	}//end testAnOpenProcessIsLeftOpen()

	/**
	 * A process that refused local files (as Nextcloud installs it) validates and is left refusing them.
	 *
	 * @return void
	 */
	public function testABlockingProcessIsLeftBlocking(): void {
		$validator = new BpmnSchemaValidator();
		libxml_set_external_entity_loader(static fn (): mixed => null);
		$this->assertFalse(self::loads(path: $validator->rootSchema()), 'precondition: the loader blocks');

		$this->assertNull($validator->firstViolation(document: $this->validDocument()), 'the scoped loader serves the vendored set');

		$this->assertFalse(self::loads(path: $validator->rootSchema()), 'a blocking loader is back');
	}//end testABlockingProcessIsLeftBlocking()
}//end class
