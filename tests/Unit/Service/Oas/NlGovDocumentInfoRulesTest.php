<?php

/**
 * NlGovDocumentInfoRules: the OpenAPI version, the contact details, the semantic version,
 * the publication note and TLS on every server of a generated OpenAPI document.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-every-rule-of-the-nlgov-api-design-rules-is-reported
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssueLog::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovDocumentInfoRules::class)]
class NlGovDocumentInfoRulesTest extends TestCase {

	/**
	 * A document that meets every info rule.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(): array {
		return [
			'openapi' => '3.1.0',
			'info' => [
				'version' => '2.4.1',
				'contact' => ['name' => 'Conduction', 'url' => 'https://conduction.nl', 'email' => 'info@conduction.nl'],
			],
			'servers' => [['url' => 'https://example.nl/apps/openregister/api/']],
		];
	}//end document()

	/**
	 * The findings of one document, as rule id => [path, message] in report order.
	 *
	 * @param array<string, mixed> $oas The document.
	 *
	 * @return array<string, list<array{0: string, 1: string}>>
	 */
	private static function findings(array $oas): array {
		$report = new OasValidationReport();
		(new NlGovDocumentInfoRules(new NlGovFindings($report)))->check($oas);

		$byRule = [];
		foreach ($report->getWarnings() as $issue) {
			$byRule[(string)($issue['rule'] ?? '')][] = [$issue['path'], $issue['message']];
		}

		return $byRule;
	}//end findings()

	/**
	 * A document that meets the rules gets only the publication note, naming where it is served.
	 *
	 * @return void
	 */
	public function testAConformingDocumentGetsOnlyThePublicationNote(): void {
		$findings = self::findings(self::document());

		$this->assertSame(['/core/publish-openapi'], array_keys($findings));
		[$path, $message] = $findings['/core/publish-openapi'][0];
		$this->assertSame('servers.0.url', $path);
		$this->assertStringContainsString('https://example.nl/apps/openregister/api/registers/{id}/oas', $message);
		$this->assertStringContainsString('not at https://example.nl/apps/openregister/api/openapi.json', $message);
	}//end testAConformingDocumentGetsOnlyThePublicationNote()

	/**
	 * An OpenAPI version other than 3.x, or none, is flagged with the declared value.
	 *
	 * @return void
	 */
	public function testAnOpenApiVersionOtherThanThreeIsFlagged(): void {
		$swagger = self::document();
		$swagger['openapi'] = '2.0';
		$this->assertSame([['openapi', 'The document declares OpenAPI "2.0", not 3.x.']], self::messagesOf(self::findings($swagger), '/core/doc-openapi'));

		$missing = self::document();
		unset($missing['openapi']);
		$this->assertStringContainsString('OpenAPI "", not 3.x', self::findings($missing)['/core/doc-openapi'][0][1]);
	}//end testAnOpenApiVersionOtherThanThreeIsFlagged()

	/**
	 * Contact details missing a name, url or email, or holding blanks, are flagged once with every gap.
	 *
	 * @return void
	 */
	public function testIncompleteContactDetailsAreFlaggedOnceWithEveryGap(): void {
		$oas = self::document();
		$oas['info']['contact'] = ['name' => '  ', 'email' => 'info@conduction.nl'];

		$this->assertSame(
			[['info.contact', 'The contact details have no name, url.']],
			self::messagesOf(self::findings($oas), '/core/doc-openapi-contact')
		);

		unset($oas['info']['contact']);
		$this->assertStringContainsString('no name, url, email', self::findings($oas)['/core/doc-openapi-contact'][0][1]);
	}//end testIncompleteContactDetailsAreFlaggedOnceWithEveryGap()

	/**
	 * An info version that is not MAJOR.MINOR.PATCH is flagged.
	 *
	 * @return void
	 */
	public function testAVersionThatIsNotSemanticIsFlagged(): void {
		$oas = self::document();
		$oas['info']['version'] = 'v2';

		$this->assertSame(
			[['info.version', '"v2" is not a semantic version (MAJOR.MINOR.PATCH).']],
			self::messagesOf(self::findings($oas), '/core/semver')
		);
	}//end testAVersionThatIsNotSemanticIsFlagged()

	/**
	 * Every server whose URL is not https is flagged at its own index; others are not.
	 *
	 * @return void
	 */
	public function testEveryServerWithoutTlsIsFlagged(): void {
		$oas = self::document();
		$oas['servers'] = [
			['url' => 'HTTPS://secure.example.nl'],
			['url' => 'http://plain.example.nl'],
			['description' => 'no url'],
			['url' => 'http://localhost:8080'],
		];

		$this->assertSame(
			[
				['servers.1.url', 'The server URL "http://plain.example.nl" does not use TLS (https).'],
				['servers.3.url', 'The server URL "http://localhost:8080" does not use TLS (https).'],
			],
			self::messagesOf(self::findings($oas), '/core/transport/tls')
		);
	}//end testEveryServerWithoutTlsIsFlagged()

	/**
	 * A document without servers still gets the publication note, and no TLS finding.
	 *
	 * @return void
	 */
	public function testADocumentWithoutServersHasNoTlsFinding(): void {
		$oas = self::document();
		$oas['servers'] = 'none';
		$findings = self::findings($oas);

		$this->assertArrayNotHasKey('/core/transport/tls', $findings);
		$this->assertStringContainsString(' at /registers/{id}/oas', $findings['/core/publish-openapi'][0][1]);
	}//end testADocumentWithoutServersHasNoTlsFinding()

	/**
	 * The findings of one rule with the rule's report prefix taken off the message.
	 *
	 * @param array<string, list<array{0: string, 1: string}>> $findings The findings by rule.
	 * @param string                                           $rule     The rule id.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	private static function messagesOf(array $findings, string $rule): array {
		return array_map(
			static fn (array $finding): array => [$finding[0], (string)preg_replace('/^.*?'.preg_quote($rule, '/').': /', '', $finding[1])],
			($findings[$rule] ?? [])
		);
	}//end messagesOf()
}//end class
