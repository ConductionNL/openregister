<?php

/**
 * EnabledAnnotationTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\EnabledAnnotation;
use PHPUnit\Framework\TestCase;

/**
 * Tests the enabled-annotation reads moved out of Schema, and that Schema still answers through them.
 */
class EnabledAnnotationTest extends TestCase {

	/**
	 * A block counts only when it is an array whose enabled is exactly true.
	 *
	 * @return void
	 */
	public function testBlockEnabled(): void {
		$annotation = new EnabledAnnotation();

		$this->assertTrue($annotation->blockEnabled(configuration: ['k' => ['enabled' => true]], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: ['k' => ['enabled' => 'true']], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: ['k' => ['enabled' => false]], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: ['k' => []], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: ['k' => true], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: [], key: 'k'));
		$this->assertFalse($annotation->blockEnabled(configuration: null, key: 'k'));
	}//end testBlockEnabled()

	/**
	 * A flag counts only when it is exactly true.
	 *
	 * @return void
	 */
	public function testFlagEnabled(): void {
		$annotation = new EnabledAnnotation();

		$this->assertTrue($annotation->flagEnabled(configuration: ['k' => true], key: 'k'));
		$this->assertFalse($annotation->flagEnabled(configuration: ['k' => 1], key: 'k'));
		$this->assertFalse($annotation->flagEnabled(configuration: ['k' => ['enabled' => true]], key: 'k'));
		$this->assertFalse($annotation->flagEnabled(configuration: [], key: 'k'));
		$this->assertFalse($annotation->flagEnabled(configuration: null, key: 'k'));
	}//end testFlagEnabled()

	/**
	 * Schema's archive, preservation and context-chat answers read their own annotation.
	 *
	 * @return void
	 */
	public function testSchemaAnswersThroughTheAnnotation(): void {
		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-archive'     => ['enabled' => true],
			'x-openregister-preserve'    => ['enabled' => false],
			'x-openregister-contextchat' => true,
		]);

		$this->assertTrue($schema->isArchivingEnabled());
		$this->assertFalse($schema->isPreservationEnabled());
		$this->assertTrue($schema->isContextChatIndexingEnabled());

		$other = new Schema();
		$other->setConfiguration(['x-openregister-preserve' => ['enabled' => true]]);

		$this->assertFalse($other->isArchivingEnabled());
		$this->assertTrue($other->isPreservationEnabled());
		$this->assertFalse($other->isContextChatIndexingEnabled());
	}//end testSchemaAnswersThroughTheAnnotation()
}//end class
