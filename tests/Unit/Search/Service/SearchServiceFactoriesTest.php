<?php

/**
 * Unit tests for the small search factories: the unique-hint validator, the
 * session placeholder resolver and the report writer set.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Quality\UniqueHintAnnotationValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolvers;
use OCA\OpenRegister\Search\Service\SearchAnnotationValidators;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\SearchAnnotationValidators::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolvers::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
class SearchServiceFactoriesTest extends TestCase {

	public function testTheUniqueHintValidatorIsTheConcreteOne(): void {
		$this->assertInstanceOf(UniqueHintAnnotationValidator::class, SearchAnnotationValidators::uniqueHint());
	}

	public function testTheSessionResolverResolvesTheCurrentUserFromThatSession(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('lars');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$resolver = PlaceholderResolvers::forSession($session);

		$this->assertInstanceOf(PlaceholderResolver::class, $resolver);
		$this->assertSame('lars', $resolver->resolve('$currentUser'));
	}

	public function testTheWriterSetHoldsTheWritersItWasGiven(): void {
		$spreadsheet = $this->createMock(SpreadsheetReportWriter::class);
		$html        = $this->createMock(HtmlReportWriter::class);
		$pdf         = $this->createMock(PdfReportWriter::class);

		$writers = new ReportWriters($spreadsheet, $html, $pdf);

		$this->assertSame([$spreadsheet, $html, $pdf], [$writers->spreadsheetWriter, $writers->htmlWriter, $writers->pdfWriter]);
	}
}
