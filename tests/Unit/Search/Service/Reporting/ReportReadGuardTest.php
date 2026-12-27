<?php

/**
 * Tests for the read check a report figure passes first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ReportReadGuard refuses a figure over a schema or a property the reader may not read.
 */
final class ReportReadGuardTest extends TestCase {

	/**
	 * A guard whose schema check throws the given error (or nothing) and whose property rules deny the given names.
	 *
	 * @param \Throwable|null $schemaRefusal What the schema check throws, null to pass.
	 * @param string[]        $hidden        The properties the reader may not read.
	 *
	 * @return ReportReadGuard
	 */
	private function guard(?\Throwable $schemaRefusal=null, array $hidden=[]): ReportReadGuard {
		$permissions = $this->createMock(originalClassName: SchemaPermissionCheckInterface::class);
		if ($schemaRefusal !== null) {
			$permissions->method('checkPermission')->willThrowException($schemaRefusal);
		}

		$rules = $this->createMock(originalClassName: PropertyReadRulesInterface::class);
		$rules->method('couldReadProperty')->willReturnCallback(
			static fn ($schema, string $property): bool => in_array(needle: $property, haystack: $hidden, strict: true) === false
		);

		return new ReportReadGuard(permissions: $permissions, propertyRbac: $rules);
	}//end guard()

	/**
	 * Readable properties and metadata columns pass, whatever the property rules say about the metadata.
	 *
	 * @return void
	 */
	public function testReadableFieldsAndMetadataPass(): void {
		$this->guard(hidden: ['@self.owner', '_created'])->assertReadable(schema: new Schema(), fields: ['title', '@self.owner', '_created']);
		$this->addToAssertionCount(count: 1);
	}//end testReadableFieldsAndMetadataPass()

	/**
	 * A property the reader may not read refuses the figure and names the property.
	 *
	 * @return void
	 */
	public function testAHiddenPropertyIsRefused(): void {
		$this->expectException(exception: NotAuthorizedException::class);
		$this->expectExceptionMessage(message: 'This figure reads salary, which you may not read, so it cannot be computed for you.');

		$this->guard(hidden: ['salary'])->assertReadable(schema: new Schema(), fields: ['title', 'salary']);
	}//end testAHiddenPropertyIsRefused()

	/**
	 * A schema refusal passes through as is.
	 *
	 * @return void
	 */
	public function testASchemaRefusalPassesThrough(): void {
		$refusal = new NotAuthorizedException(message: 'No read on this schema');
		try {
			$this->guard(schemaRefusal: $refusal)->assertReadable(schema: new Schema(), fields: []);
			self::fail(message: 'The schema refusal was not thrown.');
		} catch (NotAuthorizedException $e) {
			self::assertSame(expected: $refusal, actual: $e);
		}
	}//end testASchemaRefusalPassesThrough()

	/**
	 * Any other failure of the schema check becomes a refusal with the same message.
	 *
	 * @return void
	 */
	public function testAnyOtherSchemaFailureBecomesARefusal(): void {
		$this->expectException(exception: NotAuthorizedException::class);
		$this->expectExceptionMessage(message: 'permission store down');

		$this->guard(schemaRefusal: new RuntimeException('permission store down'))->assertReadable(schema: new Schema(), fields: ['title']);
	}//end testAnyOtherSchemaFailureBecomesARefusal()
}//end class
