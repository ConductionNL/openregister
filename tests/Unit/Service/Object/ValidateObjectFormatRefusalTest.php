<?php

/**
 * A save holding an email or web address that does not match its format is
 * refused, and the refusal names the property.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\ValidateObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UserFormat::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendedFieldCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RefLoopGuardParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationErrorMessages::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationSchemaSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeclaredErrorMessage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser::class)]
#[UsesClass(\OCA\OpenRegister\Formats\EmailFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\IbanFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\NlPhoneFormat::class)]
#[UsesClass(\OCA\OpenRegister\Formats\WebsiteFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfParsers::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\DutchStringFormats::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\FormattedProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\WebStringFormats::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft06::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft07::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft201909::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft202012::class)]
class ValidateObjectFormatRefusalTest extends TestCase {

	/**
	 * The validator under test.
	 *
	 * @var ValidateObject
	 */
	private ValidateObject $validator;

	/**
	 * Build the validator over stand-in stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')->willReturn('http://localhost:8080');

		$this->validator = new ValidateObject(
			schemas: new ValidationSchemaSource(
				config: $this->createMock(IAppConfig::class),
				schemaMapper: $this->createMock(SchemaMapper::class),
				urlGenerator: $urlGenerator
			),
			lookups: new ValidationLookups(objectMapper: $this->createMock(MagicMapper::class), userManager: $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * The schema entity the objects are saved against.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('contact');
		$schema->setTitle('Contact');
		return $schema;
	}//end schema()

	/**
	 * A schema object with one string property of the given format.
	 *
	 * @param string $property The property name.
	 * @param string $format   Its format.
	 *
	 * @return object
	 */
	private function formatSchema(string $property, string $format): object {
		return json_decode(
			json_encode(
				[
					'type' => 'object',
					'properties' => [
						$property => ['type' => 'string', 'format' => $format],
					],
				]
			)
		);
	}//end formatSchema()

	/**
	 * The two checked formats, each with a value that matches and one that does not.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function formats(): array {
		return [
			'email' => ['email', 'email', 'jan@example.nl', 'jan-at-example'],
			'web address' => ['website', 'uri', 'https://example.nl/contact', 'not a web address'],
		];
	}//end formats()

	/**
	 * A wrong value is refused with a message that names the property; a
	 * right one is accepted.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#scenario-a-wrong-email-address-is-refused
	 *
	 * @param string $property The property.
	 * @param string $format   Its format.
	 * @param string $valid    A value matching the format.
	 * @param string $invalid  A value that does not.
	 *
	 * @return void
	 */
	#[DataProvider('formats')]
	public function testAValueNotMatchingItsFormatIsRefusedByName(string $property, string $format, string $valid, string $invalid): void {
		$schemaObject = $this->formatSchema(property: $property, format: $format);

		$refused = $this->validator->validateObject([$property => $invalid], $this->schema(), $schemaObject);
		$accepted = $this->validator->validateObject([$property => $valid], $this->schema(), $schemaObject);

		$this->assertFalse($refused->isValid());
		$this->assertStringContainsString($property, $this->validator->generateErrorMessage($refused));
		$this->assertTrue($accepted->isValid());
	}//end testAValueNotMatchingItsFormatIsRefusedByName()
	/**
	 * Values the form clients' check (`tests/Unit/Formats/fixtures/form-validations.js`)
	 * refuses, each with its format and a value the client accepts.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function clientRefusals(): array {
		return [
			'email without a top-level domain' => ['email', 'jan@voorbeeld', 'jan@voorbeeld.nl'],
			'email with a one-letter top-level domain' => ['email', 'jan@voorbeeld.n', 'jan@voorbeeld.nl'],
			'email with an address literal' => ['email', 'jan@[127.0.0.1]', 'jan.de-vries+post@sub.voorbeeld.nl'],
			'email with a space' => ['email', 'jan de vries@voorbeeld.nl', 'jan@voorbeeld.nl'],
			'website www and only a tld' => ['website', 'www.nl', 'www.voorbeeld.nl'],
			'website without a host' => ['website', 'http://.nl', 'https://voorbeeld.nl/contact'],
			'website with a hyphen-only label' => ['website', 'just.---.nl', 'voorbeeld.nl'],
			'nl-phone without trunk or country code' => ['nl-phone', '612345678', '06 1234 5678'],
			'nl-phone too short' => ['nl-phone', '+31 6 1234', '+31612345678'],
		];
	}//end clientRefusals()

	/**
	 * What the form client refuses, a direct save refuses too (REQ: the API
	 * rejects what the UI rejects); what it accepts, a save accepts.
	 *
	 * @param string $format   The named format.
	 * @param string $refused  A value the client refuses.
	 * @param string $accepted A value the client accepts.
	 *
	 * @return void
	 */
	#[DataProvider('clientRefusals')]
	public function testTheApiRefusesWhatTheFormClientRefuses(string $format, string $refused, string $accepted): void {
		$schemaObject = $this->formatSchema(property: 'veld', format: $format);

		$this->assertFalse($this->validator->validateObject(['veld' => $refused], $this->schema(), $schemaObject)->isValid(), $refused);
		$this->assertTrue($this->validator->validateObject(['veld' => $accepted], $this->schema(), $schemaObject)->isValid(), $accepted);
	}//end testTheApiRefusesWhatTheFormClientRefuses()
}//end class
