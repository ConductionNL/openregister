<?php

/**
 * IdentifierSchemeDeclarations — the current and the previous identifier declaration of a property.
 *
 * A scheme change reads each issued value through the previous format and renders it in the current one; both must be counter declarations.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationReader;
use Throwable;

/**
 * The current and a previous counter declaration of one schema property.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeDeclarations {

	/**
	 * Constructor.
	 *
	 * @param Schema $schema   The schema.
	 * @param string $property The generated identifier property.
	 */
	public function __construct(
		private readonly Schema $schema,
		private readonly string $property,
	) {
	}//end __construct()

	/**
	 * The property's current declaration, which must be a counter.
	 *
	 * @return GeneratedIdentifierDeclarationInterface
	 *
	 * @throws InvalidArgumentException When the property is not a counter-generated identifier.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function current(): GeneratedIdentifierDeclarationInterface {
		$definition = $this->propertyOf();
		$declaration = GeneratedIdentifierDeclarationReader::fromProperty(property: $definition, path: $this->property);
		if ($declaration === null) {
			throw new InvalidArgumentException(sprintf('"%s" is not a generated identifier.', $this->property));
		}

		return self::counter(declaration: $declaration);
	}//end current()

	/**
	 * The property's declaration as it was, with the previous format.
	 *
	 * @param string $previousFormat The previous format.
	 *
	 * @return GeneratedIdentifierDeclarationInterface
	 *
	 * @throws InvalidArgumentException When the previous format is empty, unchanged or unusable.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function previous(string $previousFormat): GeneratedIdentifierDeclarationInterface {
		$definition = $this->propertyOf();
		$annotation = (array)($definition[GeneratedIdentifierDeclaration::ANNOTATION] ?? []);
		$previousFormat = trim($previousFormat);
		if ($previousFormat === '' || $previousFormat === (string)($annotation['format'] ?? '')) {
			throw new InvalidArgumentException('Give the previous format of the identifier; it must differ from the current one.');
		}

		$definition[GeneratedIdentifierDeclaration::ANNOTATION] = array_replace($annotation, ['format' => $previousFormat]);
		try {
			$declaration = GeneratedIdentifierDeclarationReader::fromProperty(property: $definition, path: $this->property);
		} catch (Throwable $e) {
			throw new InvalidArgumentException(sprintf('The previous format is not usable: %s', $e->getMessage()), previous: $e);
		}

		return self::counter(declaration: $declaration);
	}//end previous()

	/**
	 * A schema property's definition.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the schema has no such property.
	 */
	private function propertyOf(): array {
		$definition = ($this->schema->getProperties()[$this->property] ?? null);
		if (is_array($definition) === false) {
			throw new InvalidArgumentException(sprintf('Schema %s has no property "%s".', (string)$this->schema->getId(), $this->property));
		}

		return $definition;
	}//end propertyOf()

	/**
	 * A counter declaration; a random code carries no number to rewrite.
	 *
	 * @param GeneratedIdentifierDeclarationInterface|null $declaration The declaration.
	 *
	 * @return GeneratedIdentifierDeclarationInterface
	 *
	 * @throws InvalidArgumentException When it is absent or random.
	 */
	private static function counter(?GeneratedIdentifierDeclarationInterface $declaration): GeneratedIdentifierDeclarationInterface {
		if ($declaration === null || $declaration->isRandom() === true) {
			throw new InvalidArgumentException('A scheme change rewrites counter identifiers; a random code has no number to carry over.');
		}

		return $declaration;
	}//end counter()
}//end class
