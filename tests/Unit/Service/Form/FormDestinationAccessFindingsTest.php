<?php

/**
 * The destination family of findings: staging, and closed to the audience.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Form\FormDestinationAccessFindings;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class FormDestinationAccessFindingsTest extends TestCase {

	private FormDestinationAccessFindings $findings;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$this->findings = new FormDestinationAccessFindings(l10n: $l10n);
	}//end setUp()

	/**
	 * A schema with the given configuration and authorization.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 * @param array<string, mixed> $authorization The authorization block.
	 */
	private function schema(array $configuration = [], array $authorization = []): Schema {
		$schema = new Schema();
		$schema->setSlug('case');
		$schema->setConfiguration($configuration);
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schema()

	/**
	 * The codes of the findings.
	 *
	 * @param array<int, array{code: string}> $findings The findings.
	 *
	 * @return array<int, string>
	 */
	private function codes(array $findings): array {
		return array_column($findings, 'code');
	}//end codes()

	public function testAnInternalFormOnAnOpenSchemaHasNoFindings(): void {
		$this->assertSame([], $this->findings->findings(schema: $this->schema(), audience: ''));
	}//end testAnInternalFormOnAnOpenSchemaHasNoFindings()

	public function testAStagingSchemaIsRefusedForEveryAudience(): void {
		$staging = $this->schema(configuration: ['staging' => true]);

		$this->assertSame([FormDestinationValidator::DESTINATION_IS_STAGING], $this->codes($this->findings->findings(schema: $staging, audience: '')));
		$this->assertSame([FormDestinationValidator::DESTINATION_IS_STAGING], $this->codes($this->findings->findings(schema: $staging, audience: 'portal-system')));
	}//end testAStagingSchemaIsRefusedForEveryAudience()

	public function testAPublicFormNeedsAPublicCreateGrant(): void {
		$closed = $this->schema(authorization: ['create' => ['editors']]);
		$open = $this->schema(authorization: ['create' => [['group' => 'public']]]);

		$this->assertSame([FormDestinationValidator::DESTINATION_NOT_PUBLIC], $this->codes($this->findings->findings(schema: $closed, audience: 'public')));
		$this->assertSame([], $this->findings->findings(schema: $open, audience: 'public'));
	}//end testAPublicFormNeedsAPublicCreateGrant()

	public function testAnAuthenticatedFormAcceptsAnAuthenticatedGrantAndAPortalSystemFormSkipsTheCheck(): void {
		$authenticated = $this->schema(authorization: ['create' => ['authenticated']]);

		$this->assertSame([], $this->findings->findings(schema: $authenticated, audience: 'authenticated'));
		$this->assertSame([FormDestinationValidator::DESTINATION_NOT_PUBLIC], $this->codes($this->findings->findings(schema: $authenticated, audience: 'public')));
		$this->assertSame([], $this->findings->findings(schema: $this->schema(authorization: ['create' => ['editors']]), audience: 'portal-system'));
	}//end testAnAuthenticatedFormAcceptsAnAuthenticatedGrantAndAPortalSystemFormSkipsTheCheck()
}//end class
