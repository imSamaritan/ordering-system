<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\PdfReportService;
use App\Support\Timezone;
use PHPUnit\Framework\TestCase;

final class TimezoneTest extends TestCase
{
    private string $originalTimezone;

    protected function setUp(): void
    {
        $this->originalTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->originalTimezone);
    }

    public function testResolveFallsBackToJohannesburgForEmptyOrInvalidValues(): void
    {
        $this->assertSame('Africa/Johannesburg', Timezone::DEFAULT_TIMEZONE);
        $this->assertSame('Africa/Johannesburg', Timezone::resolve(null));
        $this->assertSame('Africa/Johannesburg', Timezone::resolve(''));
        $this->assertSame('Africa/Johannesburg', Timezone::resolve('   '));
        $this->assertSame('Africa/Johannesburg', Timezone::resolve('Not/A_Real_Zone'));
    }

    public function testResolveAcceptsValidIanaIdentifiers(): void
    {
        $this->assertSame('Africa/Johannesburg', Timezone::resolve('Africa/Johannesburg'));
        $this->assertSame('UTC', Timezone::resolve('UTC'));
        $this->assertSame('Europe/London', Timezone::resolve('  Europe/London  '));
    }

    public function testApplySetsPhpDefaultTimezone(): void
    {
        date_default_timezone_set('UTC');
        $this->assertSame('UTC', date_default_timezone_get());

        $applied = Timezone::apply('Africa/Johannesburg');
        $this->assertSame('Africa/Johannesburg', $applied);
        $this->assertSame('Africa/Johannesburg', date_default_timezone_get());
    }

    public function testMysqlOffsetAndLabelForJohannesburg(): void
    {
        $this->assertSame('+02:00', Timezone::mysqlOffset('Africa/Johannesburg'));
        $this->assertSame('+00:00', Timezone::mysqlOffset('UTC'));
        $this->assertSame('SAST', Timezone::label('Africa/Johannesburg'));
        $this->assertSame('UTC', Timezone::label('UTC'));
    }

    public function testPdfReportServiceIncludesTimezoneLabelInDefaultGeneratedAt(): void
    {
        $service = new PdfReportService('Fresh Produce Ordering', 'R', 'ZAR', 'Africa/Johannesburg');

        $html = $service->renderCustomerStatementHtml([
            'company_name' => 'Cape Greens',
            'contact_name' => 'Thabo Mokoena',
            'email' => 'thabo@capegreens.co.za',
            'phone' => '+27 21 555 0100',
            'location' => 'Cape Town',
        ], []);

        $this->assertStringContainsString('SAST', $html);
    }
}
