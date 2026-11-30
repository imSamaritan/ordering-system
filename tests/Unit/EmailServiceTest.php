<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\EmailService;
use PHPUnit\Framework\TestCase;

final class EmailServiceTest extends TestCase
{
    public function testExtractDomainReturnsLowercaseValidDomain(): void
    {
        $this->assertSame(
            'asamaritan-order-management-sys.co.za',
            EmailService::extractDomain('No-Reply@ASamaritan-Order-Management-Sys.co.za ')
        );
        $this->assertSame(
            'freshproduce.co.za',
            EmailService::extractDomain('orders@freshproduce.co.za')
        );
    }

    public function testExtractDomainRejectsMalformedOrLocalhostValues(): void
    {
        $this->assertNull(EmailService::extractDomain(''));
        $this->assertNull(EmailService::extractDomain('no-at-symbol'));
        $this->assertNull(EmailService::extractDomain('user@localhost'));
        $this->assertNull(EmailService::extractDomain('user@bad domain.co.za'));
    }
}
