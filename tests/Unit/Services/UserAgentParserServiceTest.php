<?php

namespace Tests\Unit\Services;

use App\Services\UserAgentParserService;
use PHPUnit\Framework\TestCase;

class UserAgentParserServiceTest extends TestCase
{
    private UserAgentParserService $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new UserAgentParserService;
    }

    public function test_parses_chrome_on_windows_desktop(): void
    {
        $p = $this->parser->parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        $this->assertSame('Chrome', $p['browser']);
        $this->assertSame('Windows', $p['os']);
        $this->assertSame('desktop', $p['device_type']);
        $this->assertSame('120.0.0.0', $p['browser_version']);
    }

    public function test_parses_safari_on_iphone_mobile(): void
    {
        $p = $this->parser->parse('Mozilla/5.0 (iPhone; CPU iPhone OS 17_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.1 Mobile/15E148 Safari/604.1');
        $this->assertSame('Safari', $p['browser']);
        $this->assertSame('iOS', $p['os']);
        $this->assertSame('mobile', $p['device_type']);
    }

    public function test_parses_firefox(): void
    {
        $p = $this->parser->parse('Mozilla/5.0 (X11; Linux x86_64; rv:121.0) Gecko/20100101 Firefox/121.0');
        $this->assertSame('Firefox', $p['browser']);
        $this->assertSame('Linux', $p['os']);
    }

    public function test_detects_googlebot(): void
    {
        $p = $this->parser->parse('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->assertSame('bot', $p['device_type']);
        $this->assertTrue($this->parser->isBot('Googlebot'));
    }

    public function test_handles_unknown_user_agent(): void
    {
        $p = $this->parser->parse(null);
        $this->assertSame('Unknown', $p['browser']);
        $this->assertSame('Unknown', $p['os']);
    }
}
