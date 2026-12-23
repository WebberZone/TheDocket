<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tools_page_requires_authentication(): void
    {
        $this->get('/tools')->assertRedirect('/login');
        $this->post('/tools/clear-cache')->assertRedirect('/login');
    }

    public function test_release_notes_render_as_safe_markdown(): void
    {
        $notes = "### Added\n\n- Add **Share to Docket** and [read the guide](https://example.test/docs).\n\n<script>alert(1)</script>\n\n[unsafe](javascript:alert(1))";

        $this->actingAs(User::factory()->create())
            ->withSession(['release_update' => [
                'available' => true,
                'latest' => '0.18.0',
                'current' => '0.17.0',
                'download_size' => 1_000_000,
                'notes' => $notes,
                'current_is_newer' => false,
            ]])
            ->get('/tools')
            ->assertOk()
            ->assertSee('<h3>Added</h3>', false)
            ->assertSee('<strong>Share to Docket</strong>', false)
            ->assertSee('<a href="https://example.test/docs">read the guide</a>', false)
            ->assertDontSee('<script>', false)
            ->assertDontSee('href="javascript:', false)
            ->assertSee('View update details')
            ->assertSee('id="release-details-dialog"', false)
            ->assertSee('Docket update details')
            ->assertSee('What\'s new since 0.17.0')
            ->assertSee('Loading release notes…')
            ->assertDontSee('<summary class="cursor-pointer text-sm font-medium text-slate-700">Release notes</summary>', false);

        $html = (string) $this->actingAs(User::factory()->create())
            ->withSession(['release_update' => [
                'available' => true,
                'latest' => '0.18.0',
                'current' => '0.17.0',
                'download_size' => 1_000_000,
                'notes' => $notes,
                'current_is_newer' => false,
            ]])
            ->get('/tools')
            ->assertOk()
            ->getContent();

        $installAction = route('tools.updates.install', [], false);
        $this->assertSame(2, substr_count($html, 'data-release-install'));
        $this->assertSame(2, substr_count($html, 'action="'.$installAction.'"'));
        $this->assertSame(2, substr_count($html, 'name="version" value="0.18.0"'));
    }

    public function test_unknown_tool_returns_404_rather_than_running_anything(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/tools/rm-rf-everything')
            ->assertNotFound();
    }
}
