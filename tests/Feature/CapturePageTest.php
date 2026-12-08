<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CapturePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_capture_page_shows_current_capture_options_and_navigation(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/capture')
            ->assertOk()
            ->assertSee('Save to Docket')
            ->assertSee('Review a link before saving it')
            ->assertDontSee('Docket always asks you to confirm')
            ->assertSee('encodeURIComponent(location.href)')
            ->assertSee('draggable="true"', false)
            ->assertSee('Share to Docket')
            ->assertSee('Download Share to Docket')
            ->assertSee('Share Sheet collection')
            ->assertSee('Details')
            ->assertSee('Storage')
            ->assertSee('docket_url')
            ->assertSee('https://read.example.com')
            ->assertSee('red Delete button')
            ->assertSee('blue key in Get Stored Content')
            ->assertSee('do not reinstall')
            ->assertSee('This Safari share sheet runs the Shortcut')
            ->assertSee(route('capture.shortcut.download'), false)
            ->assertSee('Chrome Web Store')
            ->assertSee('Firefox Add-ons')
            ->assertSee('Safari')
            ->assertSee(route('capture.index'), false);
    }

    public function test_capture_page_requires_sign_in(): void
    {
        $this->get('/capture')->assertRedirect('/login');
    }

    public function test_shortcut_download_returns_the_signed_artifact_bytes(): void
    {
        $bytes = file_get_contents(resource_path('downloads/Share to Docket.shortcut'));

        $this->actingAs(User::factory()->create())
            ->get(route('capture.shortcut.download'))
            ->assertOk()
            ->assertDownload('Share to Docket.shortcut')
            ->assertStreamedContent($bytes);
    }

    public function test_shortcut_download_requires_sign_in(): void
    {
        $this->get(route('capture.shortcut.download'))->assertRedirect('/login');
    }
}
