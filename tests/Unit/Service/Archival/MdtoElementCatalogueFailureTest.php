<?php

declare(strict_types=1);

/**
 * The MDTO element catalogue refuses a schema it cannot trust.
 *
 * Every refusal here guards the same thing: an empty or partial catalogue
 * knows no mandatory elements, so every mapping would validate. The vendored
 * XSD is always present on a healthy install, so the function shadows stand
 * in for a missing, unreadable, malformed or empty one.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/specs/retention-management/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\MdtoElementCatalogue;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Failure paths of MdtoElementCatalogue::elements().
 */
#[CoversClass(MdtoElementCatalogue::class)]
class MdtoElementCatalogueFailureTest extends TestCase {

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	/**
	 * Serve $xsd in place of the vendored schema's bytes.
	 *
	 * @param string $xsd The schema text to read.
	 *
	 * @return void
	 */
	private function serveSchema(string $xsd): void {
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): mixed => $args[0] === realpath(MdtoElementCatalogue::XSD_PATH) ? $xsd : $real(...$args)
		);
	}

	public function testAMissingSchemaIsRefusedByName(): void {
		FunctionShadow::override('realpath', static fn (array $args, callable $real): mixed => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'The vendored MDTO schema is missing at ' . MdtoElementCatalogue::XSD_PATH
			. ', so which elements MDTO demands cannot be established'
		);

		(new MdtoElementCatalogue())->elements();
	}

	public function testAnUnreadableSchemaIsRefusedAsMissing(): void {
		FunctionShadow::override('is_readable', static fn (array $args, callable $real): mixed => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The vendored MDTO schema is missing at ' . MdtoElementCatalogue::XSD_PATH);

		(new MdtoElementCatalogue())->elements();
	}

	public function testASchemaWhoseBytesCannotBeReadIsRefused(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): mixed => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'The vendored MDTO schema at ' . realpath(MdtoElementCatalogue::XSD_PATH) . ' could not be read'
		);

		(new MdtoElementCatalogue())->elements();
	}

	public function testASchemaThatIsNotXmlIsRefused(): void {
		$this->serveSchema('<xsd:schema this is not xml');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'The vendored MDTO schema at ' . realpath(MdtoElementCatalogue::XSD_PATH) . ' could not be parsed'
		);

		(new MdtoElementCatalogue())->elements();
	}

	/**
	 * A schema with the two complex types but only a nameless element in them
	 * yields nothing, and nothing must not become an empty, permissive catalogue.
	 */
	public function testASchemaThatDeclaresNoNamedElementIsRefused(): void {
		$this->serveSchema(
			'<?xml version="1.0"?>'
			. '<xsd:schema xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
			. '<xsd:complexType name="objectType"><xsd:sequence><xsd:element name="" type="xsd:string"/></xsd:sequence></xsd:complexType>'
			. '<xsd:complexType name="informatieobjectType"><xsd:sequence/></xsd:complexType>'
			. '</xsd:schema>'
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'The vendored MDTO schema at ' . realpath(MdtoElementCatalogue::XSD_PATH) . ' yielded no element declarations. '
			. 'An empty catalogue would make every mapping valid, so this refuses instead.'
		);

		(new MdtoElementCatalogue())->elements();
	}

	/**
	 * A nameless declaration is skipped, the named ones beside it still count.
	 */
	public function testANamelessDeclarationIsSkippedAndTheRestKept(): void {
		$this->serveSchema(
			'<?xml version="1.0"?>'
			. '<xsd:schema xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
			. '<xsd:complexType name="objectType"><xsd:sequence>'
			. '<xsd:element name="" type="xsd:string"/>'
			. '<xsd:element name="identificatie" type="xsd:string"/>'
			. '<xsd:element name="aanvullendeMetagegevens" type="xsd:string" minOccurs="0"/>'
			. '</xsd:sequence></xsd:complexType>'
			. '</xsd:schema>'
		);

		self::assertSame(
			['identificatie' => true, 'aanvullendeMetagegevens' => false],
			(new MdtoElementCatalogue())->elements()
		);
	}
}
