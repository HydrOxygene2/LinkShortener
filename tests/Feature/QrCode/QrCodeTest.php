<?php

namespace Tests\Feature\QrCode;

use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_gets_svg_qr(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $res = $this->actingAs($user)->get("/urls/{$url->id}/qr");
        $res->assertOk();
        $this->assertStringContainsString('image/svg+xml', $res->headers->get('content-type'));
        $this->assertStringContainsString('<svg', $res->getContent());
    }

    public function test_owner_gets_png_qr_when_gd_available(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not available.');
        }

        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $res = $this->actingAs($user)->get("/urls/{$url->id}/qr?format=png&color=112233&bg=ffeecc");
        $res->assertOk();
        $this->assertStringContainsString('image/png', $res->headers->get('content-type'));
        // PNG magic bytes
        $this->assertStringStartsWith("\x89PNG", $res->getContent());
    }

    public function test_download_has_attachment_header(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $this->actingAs($user)->get("/urls/{$url->id}/qr/download")
            ->assertOk()
            ->assertHeader('content-disposition', "attachment; filename=qr-{$url->slug}.svg");
    }

    public function test_invalid_params_return_422(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $this->actingAs($user)->getJson("/urls/{$url->id}/qr?size=5000")->assertStatus(422);
    }

    public function test_non_owner_forbidden(): void
    {
        $url = Url::factory()->for(User::factory())->create();
        $this->actingAs(User::factory()->create())->get("/urls/{$url->id}/qr")->assertForbidden();
    }
}
