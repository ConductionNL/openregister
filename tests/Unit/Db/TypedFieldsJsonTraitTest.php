<?php

/**
 * TypedFieldsJsonTraitTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\TypedFieldsJsonTrait;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An entity using the trait serialises exactly its typed fields, dates as ISO 8601, then applies its overrides and
 * renames.
 */
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[CoversTrait(\OCA\OpenRegister\Db\TypedFieldsJsonTrait::class)]
class TypedFieldsJsonTraitTest extends TestCase {

	public function testOnlyTypedFieldsAreSerialisedWithDatesAsIso8601(): void {
		$entity = new class extends Entity {
			use TypedFieldsJsonTrait;

			/**
			 * The name (typed).
			 *
			 * @var string|null
			 */
			protected ?string $name = 'Dossier';
			/**
			 * The creation time (typed).
			 *
			 * @var DateTime|null
			 */
			protected ?DateTime $created = null;
			/**
			 * A field without a type, left out of the JSON.
			 *
			 * @var string
			 */
			protected string $untyped = 'hidden';

			/**
			 * Constructor.
			 */
			public function __construct() {
				$this->addType('name', 'string');
				$this->addType('created', 'datetime');
				$this->created = new DateTime('2026-12-28T10:15:00+00:00');
			}//end __construct()
		};
		$entity->setId(4);

		$this->assertSame(['id' => 4, 'name' => 'Dossier', 'created' => '2026-12-28T10:15:00+00:00'], $entity->jsonSerialize());
	}//end testOnlyTypedFieldsAreSerialisedWithDatesAsIso8601()

	public function testOverridesWinAndRenamesApplyAfterThem(): void {
		$entity = new class extends Entity {
			use TypedFieldsJsonTrait;

			/**
			 * The object uuid (typed, renamed).
			 *
			 * @var string|null
			 */
			protected ?string $objectUuid = 'u-1';
			/**
			 * A secret (typed, overridden).
			 *
			 * @var string|null
			 */
			protected ?string $secret = 's3cret';

			/**
			 * Constructor.
			 */
			public function __construct() {
				$this->addType('objectUuid', 'string');
				$this->addType('secret', 'string');
			}//end __construct()

			/**
			 * The overridden values.
			 *
			 * @return array<string, mixed>
			 */
			protected function jsonOverrides(): array {
				return ['secret' => '***', 'extra' => true];
			}//end jsonOverrides()

			/**
			 * The renamed keys.
			 *
			 * @return array<string, string>
			 */
			protected function jsonRenames(): array {
				return ['objectUuid' => 'object'];
			}//end jsonRenames()
		};

		$this->assertSame(['id' => null, 'object' => 'u-1', 'secret' => '***', 'extra' => true], $entity->jsonSerialize());
	}//end testOverridesWinAndRenamesApplyAfterThem()
}//end class
