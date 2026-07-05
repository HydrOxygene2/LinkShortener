<?php

namespace Tests\Unit\Services;

use App\Models\Url;
use App\Models\User;
use App\Services\UrlShortenerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class UrlShortenerServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): UrlShortenerService
    {
        return app(UrlShortenerService::class);
    }

    public function test_generates_six_character_alphanumeric_slug(): void
    {
        $slug = $this->service()->generateSlug();

        $this->assertSame(6, strlen($slug));
        $this->assertTrue(ctype_alnum($slug));
    }

    public function test_generated_slug_is_unique_and_not_reserved(): void
    {
        $slug = $this->service()->generateSlug();
        $this->assertTrue($this->service()->isSlugAvailable($slug));
        $this->assertFalse($this->service()->isSlugReserved($slug));
    }

    public function test_reserved_slugs_are_detected_case_insensitively(): void
    {
        $this->assertTrue($this->service()->isSlugReserved('admin'));
        $this->assertTrue($this->service()->isSlugReserved('ADMIN'));
        $this->assertFalse($this->service()->isSlugReserved('not-reserved-xyz'));
    }

    public function test_taken_slug_is_not_available(): void
    {
        Url::factory()->create(['slug' => 'takenslug']);
        $this->assertFalse($this->service()->isSlugAvailable('takenslug'));
    }

    public function test_rejects_non_http_schemes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service()->validateUrl('ftp://example.com');
    }

    public function test_rejects_urls_to_own_domain(): void
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $this->expectException(InvalidArgumentException::class);
        $this->service()->validateUrl('http://'.$host.'/abc');
    }

    public function test_creates_link_with_custom_slug_and_hashed_password(): void
    {
        $user = User::factory()->create();

        $url = $this->service()->create([
            'original_url' => 'https://example.com/page',
            'custom_slug' => 'my-link',
            'password' => 'secret',
            'user_id' => $user->id,
        ]);

        $this->assertSame('my-link', $url->slug);
        $this->assertTrue($url->is_custom_slug);
        $this->assertNotSame('secret', $url->password);
        $this->assertTrue(Hash::check('secret', $url->password));
    }
}
