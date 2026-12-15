<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ToggleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_toggle_is_a_native_checkbox_with_the_switch_role(): void
    {
        $html = Blade::render('<x-toggle name="images_convert_to_webp" fallback="0" :checked="true" class="mt-2" />');

        $this->assertStringContainsString('<input type="hidden" name="images_convert_to_webp" value="0">', $html);
        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('id="images_convert_to_webp" name="images_convert_to_webp" value="1" role="switch" checked', $html);
        $this->assertStringContainsString('mt-2', $html);
        $this->assertLessThan(strpos($html, 'type="checkbox"'), strpos($html, 'type="hidden"'));
    }

    public function test_an_unchecked_toggle_without_a_fallback_submits_nothing_when_off(): void
    {
        $html = Blade::render('<x-toggle id="remember_me" name="remember" />');

        $this->assertStringNotContainsString('type="hidden"', $html);
        $this->assertDoesNotMatchRegularExpression('/\schecked[\s>]/', $html);
        $this->assertStringContainsString('id="remember_me" name="remember"', $html);
    }

    public function test_on_off_settings_are_toggles_and_still_post_the_off_value(): void
    {
        $user = User::factory()->create();

        foreach ([
            '/settings/fetching' => 'images_convert_to_webp',
            '/settings/screenshots' => 'screenshots_enabled',
            '/settings/server' => 'network_behind_cloudflare',
        ] as $page => $name) {
            $html = $this->actingAs($user)->get($page)->assertOk()->getContent();

            $this->assertStringContainsString('<input type="hidden" name="'.$name.'" value="0">', $html, $page);
            $this->assertMatchesRegularExpression('/<input type="checkbox" id="'.$name.'"[^>]*role="switch"/', $html, $page);
        }
    }

    public function test_remember_me_on_the_sign_in_page_is_a_toggle(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('id="remember_me" name="remember" value="1" role="switch"', false);
    }

    public function test_the_installer_cloudflare_option_is_a_toggle(): void
    {
        $html = $this->get('/install/setup')->assertOk()->assertDontSee('Tick this')->getContent();

        $this->assertMatchesRegularExpression('/name="behind_cloudflare" value="1"\s+class="toggle" role="switch"/', $html);
    }

    public function test_only_selections_and_one_off_actions_remain_checkboxes(): void
    {
        $allowed = [
            'components/toggle.blade.php',
            'install/setup.blade.php',
            'items/index.blade.php',
            'items/partials/row.blade.php',
            'items/show.blade.php',
            'lists/index.blade.php',
            'media/index.blade.php',
            'saved-views/index.blade.php',
            'settings/backups.blade.php',
            'settings/email.blade.php',
            'tags/index.blade.php',
        ];

        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_contains((string) file_get_contents($file->getPathname()), 'type="checkbox"')) {
                $found[] = ltrim(str_replace(resource_path('views'), '', $file->getPathname()), '/');
            }
        }
        sort($found);

        $this->assertSame($allowed, $found, 'A checkbox was added or removed: use <x-toggle> for an on/off setting, or update this list for a selection.');
    }
}
