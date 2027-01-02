<?php

/**
 * File redaction asks its own port for the detection and masking settings; Configuration answers it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats;
use OCA\OpenRegister\Files\Service\File\DocumentRedactionServices;
use OCA\OpenRegister\Files\Service\File\OfficeDocumentSanitizer;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules;
use OCA\OpenRegister\Kernel\Contracts\Files\PersonDetectionSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use OCA\OpenRegister\Service\Settings\PersonDetectionSourcesReader;
use OCA\OpenRegister\Service\Settings\RedactionSettingsReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The port is bound by Configuration to the handler that already answered, and the Files classes type against it.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionServices::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionFormats::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\DocumentRedactionRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\BindingMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ContractBindings::class)]
final class RedactionSettingsPortTest extends TestCase {

	public function testConfigurationBindsThePortToTheRedactionSettingsReader(): void {
		$this->assertSame(RedactionSettingsReader::class, ContractBindings::bindings()[RedactionSettingsInterface::class]);
		$this->assertTrue(is_subclass_of(RedactionSettingsReader::class, RedactionSettingsInterface::class));
	}

	public function testThePersonDetectionSourcesAreTheirOwnBoundRole(): void {
		$this->assertSame(PersonDetectionSourcesReader::class, ContractBindings::bindings()[PersonDetectionSourcesInterface::class]);
		$this->assertTrue(is_subclass_of(RedactionSettingsInterface::class, PersonDetectionSourcesInterface::class));
		$this->assertTrue(is_subclass_of(PersonDetectionSourcesInterface::class, CapacityPolicyReaderInterface::class));
		$this->assertSame(PersonDetectionSourcesInterface::class, $this->parameterType(class: PersonCapacity::class, name: 'fileSettings'));
	}

	public function testTheRedactionPortDeclaresOnlyItsOwnFiveMethods(): void {
		$own = [];
		foreach ((new ReflectionClass(RedactionSettingsInterface::class))->getMethods() as $method) {
			if ($method->getDeclaringClass()->getName() === RedactionSettingsInterface::class) {
				$own[] = $method->getName();
			}
		}

		sort($own);
		$this->assertSame(['confidenceThreshold', 'fourEyes', 'maskForms', 'originalRetention', 'requireReview'], $own);

		$sources = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(PersonDetectionSourcesInterface::class))->getMethods());
		sort($sources);
		$this->assertSame(['capacityPolicy', 'officialsSource', 'personRegister', 'personRegisterBoost', 'placeRegister'], $sources);
	}

	public function testTheFilesClassesTypeAgainstThePort(): void {
		$this->assertSame(RedactionSettingsInterface::class, $this->parameterType(class: DocumentRedactionFormats::class, name: 'fileSettings'));
		$this->assertSame(RedactionSettingsInterface::class, $this->parameterType(class: EntityRecognitionRules::class, name: 'fileSettings'));
	}

	public function testThePortsAreOptionalAsBefore(): void {
		foreach ([DocumentRedactionFormats::class, EntityRecognitionRules::class] as $class) {
			foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
				if ($parameter->getName() === 'fileSettings') {
					$this->assertTrue($parameter->allowsNull());
					$this->assertNull($parameter->getDefaultValue());
				}
			}
		}
	}

	public function testTheDefaultThresholdKeepsItsValueAndItsHandlerName(): void {
		$this->assertSame(0.5, RedactionSettingsInterface::DEFAULT_CONFIDENCE_THRESHOLD);
		$this->assertSame(0.5, FileSettingsHandler::DEFAULT_CONFIDENCE_THRESHOLD);
	}

	public function testTheOriginalRetentionKeysAreOnThePortAndReachTheHandler(): void {
		$this->assertSame('originalRetention', RedactionSettingsInterface::ORIGINAL_RETENTION_KEY);
		$this->assertSame('keep', RedactionSettingsInterface::ORIGINAL_RETENTION_KEEP);
		$this->assertSame(RedactionSettingsInterface::ORIGINAL_RETENTION_KEY, FileSettingsHandler::ORIGINAL_RETENTION_KEY);
		$this->assertSame(RedactionSettingsInterface::ORIGINAL_RETENTION_KEEP, FileSettingsHandler::ORIGINAL_RETENTION_KEEP);
	}

	public function testTheFourEyesKeyIsOnThePortAndReachesTheHandler(): void {
		$this->assertSame('fourEyes', RedactionSettingsInterface::FOUR_EYES_KEY);
		$this->assertSame(RedactionSettingsInterface::FOUR_EYES_KEY, FileSettingsHandler::FOUR_EYES_KEY);
	}

	public function testTheRedactionBagCarriesWhateverAnswersThePort(): void {
		$settings = new class implements RedactionSettingsInterface {
			public function confidenceThreshold(): float {
				return 0.8;
			}

			public function maskForms(): array {
				return ['PERSON' => ['form' => 'initials']];
			}

			public function requireReview(): bool {
				return false;
			}

			public function fourEyes(): bool {
				return false;
			}

			public function originalRetention(): string {
				return RedactionSettingsInterface::ORIGINAL_RETENTION_KEEP;
			}

			public function capacityPolicy(): CapacityPolicy {
				return CapacityPolicy::fromStored(stored: null);
			}

			public function officialsSource(): ?array {
				return null;
			}

			public function personRegister(): ?array {
				return null;
			}

			public function personRegisterBoost(): float {
				return 0.0;
			}

			public function placeRegister(): ?array {
				return null;
			}
		};

		$bag = new DocumentRedactionServices(
			entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
			sanitizer: $this->createMock(OfficeDocumentSanitizer::class),
			formats: new DocumentRedactionFormats(
				fileSettings: $settings
			)
		);

		$this->assertSame($settings, $bag->formats->fileSettings);
		$this->assertSame(['PERSON' => ['form' => 'initials']], $bag->formats->fileSettings?->maskForms());
	}

	/**
	 * The declared type of one constructor parameter.
	 *
	 * @param class-string $class The class.
	 * @param string       $name  The parameter name.
	 *
	 * @return string The type name.
	 */
	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			$type = $parameter->getType();
			if ($parameter->getName() === $name && $type instanceof ReflectionNamedType) {
				return $type->getName();
			}
		}

		return '';
	}
}//end class
