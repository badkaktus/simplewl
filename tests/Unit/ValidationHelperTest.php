<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Requests\ValidationHelper;
use Tests\TestCase;

class ValidationHelperTest extends TestCase
{
    public function test_email_domain_is_checked_in_dns_when_enabled(): void
    {
        config(['auth.email_dns_check' => true]);

        $this->assertContains('email:rfc,dns', ValidationHelper::getEmailRules());
    }

    public function test_only_email_format_is_checked_when_dns_check_is_disabled(): void
    {
        config(['auth.email_dns_check' => false]);

        $rules = ValidationHelper::getEmailRules();

        $this->assertContains('email:rfc', $rules);
        $this->assertNotContains('email:rfc,dns', $rules);
    }
}
