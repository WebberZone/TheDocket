<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\Ai\AiException;
use App\Services\Ai\AiSettings;
use App\Services\Ai\ArticleAssistant;
use App\Services\Ai\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The AI settings and the actions on an article.
 *
 * @since 0.22.0
 */
class AiController extends Controller
{
    /**
     * @since 0.22.0
     */
    public function update(Request $request, AiSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'provider' => ['required', Rule::enum(Provider::class)],
            'models' => ['array'],
            'models.*' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/'],
            'api_keys' => ['array'],
            'api_keys.*' => ['nullable', 'string', 'max:512', 'regex:/^[\x21-\x7e]+$/'],
        ]);
        $provider = Provider::from($data['provider']);

        if ($request->boolean('enabled') && $provider->defaultModel() === '' && blank($data['models'][$provider->value] ?? null)) {
            throw ValidationException::withMessages(["models.{$provider->value}" => __('Name the model to use with :provider.', ['provider' => $provider->label()])]);
        }

        $settings->save($request->boolean('enabled'), $provider, $data['models'] ?? [], $data['api_keys'] ?? []);

        return redirect()->route('settings.show', 'ai')->with('status', 'AI settings saved.');
    }

    /**
     * @since 0.22.0
     */
    public function removeKey(Request $request, AiSettings $settings): RedirectResponse
    {
        $data = $request->validate(['provider' => ['required', Rule::enum(Provider::class)]]);
        $settings->removeKey(Provider::from($data['provider']));

        return redirect()->route('settings.show', 'ai')->with('status', 'API key removed.');
    }

    /**
     * @since 0.22.0
     */
    public function summarise(Request $request, Item $item, ArticleAssistant $assistant): RedirectResponse
    {
        return $this->run($item, fn (): string => $assistant->summarise($item, $request->boolean('again')) ? 'Summary made.' : 'The article has not changed since this summary.');
    }

    /**
     * @since 0.22.0
     */
    public function suggest(Request $request, Item $item, ArticleAssistant $assistant): RedirectResponse
    {
        return $this->run($item, fn (): string => $assistant->suggestTags($item, $request->boolean('again')) ? 'Tags suggested. Choose which to add.' : 'The article has not changed since these suggestions.');
    }

    /**
     * Add the chosen suggestions. Only stored suggestions can be added, and
     * no tag is ever removed.
     *
     * @since 0.22.0
     */
    public function apply(Request $request, Item $item): RedirectResponse
    {
        $data = $request->validate(['tags' => ['required', 'array'], 'tags.*' => ['string']]);
        $chosen = array_values(array_intersect($item->ai_tags ?? [], $data['tags']));

        if ($chosen !== []) {
            $item->attachTagNames($chosen);
            $item->forceFill(['ai_tags' => array_values(array_diff($item->ai_tags ?? [], $chosen)) ?: null])->save();
        }

        return redirect()->route('items.show', $item)->with('status', 'Tags added.');
    }

    /**
     * @since 0.22.0
     */
    public function destroy(Item $item): RedirectResponse
    {
        $item->forceFill(['ai_summary' => null, 'ai_summary_hash' => null, 'ai_tags' => null, 'ai_tags_hash' => null])->save();

        return redirect()->route('items.show', $item)->with('status', 'Generated text removed.');
    }

    /**
     * @param  callable(): string  $action
     */
    private function run(Item $item, callable $action): RedirectResponse
    {
        try {
            $message = $action();
        } catch (AiException $e) {
            $message = $e->getMessage();
        }

        return redirect()->route('items.show', $item)->with('status', $message);
    }
}
