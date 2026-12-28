<?php

/**
 * Edge branches of ExportService reached directly: refusals without a schema or an
 * office server, the untitled PDF section, translatable columns and value conversion.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\OfficeServerRequiredException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\Export\PdfReportHtml;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;

/**
 * The branches no end-to-end export reaches cheaply.
 *
 * @covers \OCA\OpenRegister\Service\ExportService
 * @uses   \OCA\OpenRegister\Service\Export\ExportRequest
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectExportRequest
 * @uses   \OCA\OpenRegister\Exception\OfficeServerRequiredException
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\JsonArrayColumn
 * @uses   \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses   \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses   \OCA\OpenRegister\Service\PropertyAccessRequest
 * @uses   \OCA\OpenRegister\Service\SchemaProperty
 * @uses   \OCA\OpenRegister\Service\Export\ExportServiceAccess
 */
class ExportServicePrivateEdgesTest extends TestCase {

	/**
	 * A service built without its constructor; tests set what they need.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface|null $rbac The property read rules; a mock when none is given.
	 *
	 * @return ExportService
	 */
	private function service(?\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface $rbac = null): ExportService {
		$reflection = new ReflectionClass(ExportService::class);
		$service    = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('access')->setValue(
			$service,
			new \OCA\OpenRegister\Service\Export\ExportServiceAccess(
				groupManager: $this->createMock(\OCP\IGroupManager::class),
				propertyRbacHandler: ($rbac ?? $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface::class)),
				reveal: new \OCA\OpenRegister\Service\Rbac\ExplicitReveal()
			)
		);

		return $service;
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param ExportService $service The service.
	 * @param string        $method  The method name.
	 * @param mixed         ...$args The arguments.
	 *
	 * @return mixed
	 */
	private static function call(ExportService $service, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ExportService::class, $method))->invoke($service, ...$args);
	}//end call()

	/**
	 * Set a property.
	 *
	 * @param ExportService $service  The service.
	 * @param string        $property The property.
	 * @param mixed         $value    The value.
	 *
	 * @return void
	 */
	private static function set(ExportService $service, string $property, mixed $value): void {
		(new ReflectionProperty(ExportService::class, $property))->setValue($service, $value);
	}//end set()

	/**
	 * JSON export refuses a request without a schema.
	 *
	 * @return void
	 */
	public function testJsonExportNeedsASchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('JSON export requires a specific schema.');

		$this->service()->jsonFor(new ExportRequest());
	}//end testJsonExportNeedsASchema()

	/**
	 * An import template refuses a request without a schema.
	 *
	 * @return void
	 */
	public function testATemplateNeedsASchema(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An import template needs a schema.');

		self::call($this->service(), 'templateRequest', new ObjectExportRequest());
	}//end testATemplateNeedsASchema()

	/**
	 * A PDF section without register or schema is titled "Export".
	 *
	 * @return void
	 */
	public function testAnUntitledPdfSectionIsCalledExport(): void {
		self::assertSame('Export', (new PdfReportHtml())->sectionTitle(new ExportRequest()));
	}//end testAnUntitledPdfSectionIsCalledExport()

	/**
	 * Rendering a PDF without an office server is refused.
	 *
	 * @return void
	 */
	public function testAPdfWithoutAnOfficeServerIsRefused(): void {
		$service = $this->service();
		self::set($service, 'officeConverter', null);

		$this->expectException(OfficeServerRequiredException::class);
		self::call($service, 'renderPdfDocument', ['<p>x</p>'], 'admin');
	}//end testAPdfWithoutAnOfficeServerIsRefused()

	/**
	 * Without a context register the languages fall back to nl and en.
	 *
	 * @return void
	 */
	public function testExportLanguagesFallBackToDutchAndEnglish(): void {
		$service = $this->service();
		self::assertSame(['nl', 'en'], self::call($service, 'resolveExportLanguages'));

		$register = new Register();
		$register->setLanguages([]);
		self::set($service, 'contextRegister', $register);
		self::assertSame(['nl', 'en'], self::call($service, 'resolveExportLanguages'));
	}//end testExportLanguagesFallBackToDutchAndEnglish()

	/**
	 * A translatable property gets one column per register language, deduplicated.
	 *
	 * @return void
	 */
	public function testATranslatablePropertyGetsAColumnPerLanguage(): void {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$service  = $this->service(rbac: $rbac);
		$register = new Register();
		$register->setLanguages(['de', 'fr', 'de']);
		self::set($service, 'contextRegister', $register);

		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string', 'translatable' => true], 'code' => ['type' => 'string']]);

		self::assertSame(
			['A' => 'id', 'B' => 'title_de', 'C' => 'title_fr', 'D' => 'code'],
			self::call($service, 'getHeaders', new ExportRequest(schema: $schema))
		);
	}//end testATranslatablePropertyGetsAColumnPerLanguage()

	/**
	 * A `field_lang` column reads that language's slot.
	 *
	 * @return void
	 */
	public function testALanguageColumnReadsItsSlot(): void {
		$object = new ObjectEntity();
		$object->setObject(['title' => ['nl' => 'Hallo', 'en' => 'Hello']]);

		self::assertSame('Hello', self::call($this->service(), 'getObjectValue', $object, 'title_en'));
	}//end testALanguageColumnReadsItsSlot()

	/**
	 * A relation value that is neither text nor a list is converted as a plain value.
	 *
	 * @return void
	 */
	public function testANonTextRelationValueIsConvertedPlainly(): void {
		self::assertSame('5', self::call($this->service(), 'resolveUuidsToNames', 5, ['5' => 'five']));
		self::assertSame('true', self::call($this->service(), 'resolveUuidsToNames', true, []));
	}//end testANonTextRelationValueIsConvertedPlainly()

	/**
	 * Objects convert through __toString or JSON; anything else is cast.
	 *
	 * @return void
	 */
	public function testValuesConvertToStrings(): void {
		$service   = $this->service();
		$stringish = new class {
			/**
			 * The text.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return 'as text';
			}//end __toString()
		};
		$plain     = new stdClass();
		$plain->a  = 'é/1';

		self::assertSame('as text', self::call($service, 'convertValueToString', $stringish));
		self::assertSame('{"a":"é/1"}', self::call($service, 'convertValueToString', $plain));

		$handle = fopen('php://memory', 'r');
		self::assertStringStartsWith('Resource id #', self::call($service, 'convertValueToString', $handle));
		fclose($handle);
	}//end testValuesConvertToStrings()
}//end class
