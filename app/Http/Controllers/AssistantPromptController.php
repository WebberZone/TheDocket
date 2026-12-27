<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * The instructions an AI app follows to connect itself. Public: it is read
 * before anyone has signed in.
 *
 * @since 0.27.0
 */
class AssistantPromptController extends Controller
{
    /**
     * @since 0.27.0
     */
    public function __invoke(): Response
    {
        $name = Branding::name();
        $text = strtr((string) file_get_contents(resource_path('prompts/connect.md')), [
            '{app}' => $name,
            '{server}' => Str::slug($name) ?: 'docket',
            '{https}' => config('docket.hosted') ? '' : "- Claude and ChatGPT on the web need a {$name} that is reachable from the internet over HTTPS.\n",
            'ADDRESS' => url('/api/mcp'),
        ]);

        return response($text, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
