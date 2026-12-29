<?php

/**
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\Configuration\ExportDeclaredScopes;
use PHPUnit\Framework\TestCase;

/**
 * The OAuth2 scopes an export declares for the groups it names.
 */
class ExportDeclaredScopesTest extends TestCase {
	/**
	 * The scopes written into a document.
	 *
	 * @param array<string, mixed> $document The export document.
	 *
	 * @return array<string, string>
	 */
	private static function scopes(array $document): array {
		return $document['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes'];
	}//end scopes()

	/**
	 * A document that names no group still declares the admin scope.
	 *
	 * @return void
	 */
	public function testNoGroupsDeclaresOnlyAdmin(): void {
		$document = (new ExportDeclaredScopes(collector: new RbacGroupCollector()))->attach(openApiSpec: ['openapi' => '3.0.0']);

		$this->assertSame(expected: ['admin' => 'Full administrative access'], actual: self::scopes(document: $document));
		$this->assertSame(expected: '3.0.0', actual: $document['openapi']);
	}//end testNoGroupsDeclaresOnlyAdmin()

	/**
	 * Register and schema groups become scopes, admin first and once.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaGroupsBecomeScopes(): void {
		$document = (new ExportDeclaredScopes(collector: new RbacGroupCollector()))->attach(
			openApiSpec: [
				'components' => [
					'registers' => ['zaken' => ['authorization' => ['read' => ['kcc', 'admin']]]],
					'schemas' => ['zaak' => ['authorization' => ['update' => [['group' => 'juristen']]]]],
				],
			]
		);

		$this->assertSame(
			expected: [
				'admin' => 'Full administrative access',
				'kcc' => 'Access for kcc group',
				'juristen' => 'Access for juristen group',
			],
			actual: self::scopes(document: $document)
		);
	}//end testRegisterAndSchemaGroupsBecomeScopes()

	/**
	 * The public scope appears only when the document names it.
	 *
	 * @return void
	 */
	public function testPublicScopeOnlyWhenNamed(): void {
		$document = (new ExportDeclaredScopes(collector: new RbacGroupCollector()))->attach(
			openApiSpec: ['components' => ['schemas' => ['page' => ['authorization' => ['read' => ['public']]]]]]
		);

		$scopes = self::scopes(document: $document);
		$this->assertSame(expected: 'Public (unauthenticated) access', actual: $scopes['public']);
		$this->assertSame(expected: ['admin', 'public'], actual: array_keys($scopes));
	}//end testPublicScopeOnlyWhenNamed()
}//end class
